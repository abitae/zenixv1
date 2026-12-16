<?php

namespace Tests\Feature\Almacen;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\Recepcion;
use App\Models\Inventario\StockLote;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use App\Models\Terceros\Proveedor;
use App\Models\Tesoreria\MetodoPago;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecepcionesTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private Moneda $soles;

    private Almacen $almacen;

    private Proveedor $proveedor;

    private Producto $producto;

    private ProductoPresentacion $caja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->usuario = User::factory()->administrador()->create();
        $this->soles = Moneda::create(['codigo' => 'PEN', 'nombre' => 'Soles', 'simbolo' => 'S/', 'es_base' => true]);
        $this->almacen = Almacen::create(['codigo' => 'ALM01', 'nombre' => 'Principal', 'es_principal' => true]);
        $this->proveedor = Proveedor::create(['numero_documento' => '20100000001', 'razon_social' => 'Droguería Sur', 'dias_credito' => 30, 'moneda_id' => $this->soles->id]);
        $unidad = UnidadMedida::create(['codigo' => 'NIU', 'nombre' => 'Unidad']);
        $cajaUm = UnidadMedida::create(['codigo' => 'BX', 'nombre' => 'Caja']);
        $this->producto = Producto::create(['codigo' => 'P001', 'nombre' => 'Amoxicilina 500mg', 'unidad_minima_id' => $unidad->id]);
        ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $unidad->id, 'nombre' => 'Unidad', 'factor' => 1]);
        $this->caja = ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $cajaUm->id, 'nombre' => 'Caja x 100', 'factor' => 100, 'es_compra' => true]);
        Serie::create(['tipo_documento' => 'ORDEN_COMPRA', 'serie' => 'OC01', 'correlativo' => 0, 'activo' => true]);
    }

    /** Orden aprobada de 10 cajas a S/ 50. */
    private function orden(): OrdenCompra
    {
        $orden = OrdenCompra::create([
            'serie_id' => Serie::query()->where('serie', 'OC01')->value('id'),
            'numero' => 'OC01-000001',
            'fecha' => now()->toDateString(),
            'proveedor_id' => $this->proveedor->id,
            'almacen_id' => $this->almacen->id,
            'moneda_id' => $this->soles->id,
            'tipo_cambio' => 1,
            'condicion_pago' => 'CREDITO_30',
            'subtotal' => 500,
            'igv' => 90,
            'total' => 590,
            'estado' => 'APROBADA',
        ]);
        $orden->detalles()->create([
            'producto_id' => $this->producto->id,
            'producto_presentacion_id' => $this->caja->id,
            'cantidad' => 10,
            'precio_unitario' => 50,
            'subtotal' => 500,
        ]);

        return $orden;
    }

    private function recibir(OrdenCompra $orden, array $lineas, array $cabecera = []): TestResponse
    {
        $detalle = $orden->detalles()->first();

        return $this->post(route('almacen.recepciones.store'), [
            'orden_compra_id' => $orden->id,
            'almacen_id' => $this->almacen->id,
            'fecha' => now()->toDateString(),
            'guia_remision' => 't001-123',
            ...$cabecera,
            'items' => array_map(fn ($l) => [
                'orden_compra_detalle_id' => $detalle->id,
                'bonificacion' => 0,
                'fecha_vencimiento' => now()->addYear()->toDateString(),
                ...$l,
            ], $lineas),
        ]);
    }

    private function factura(OrdenCompra $orden, array $lineas, array $cabecera = []): TestResponse
    {
        return $this->post(route('compras.comprobantes.store'), [
            'orden_compra_id' => $orden->id,
            'tipo_comprobante' => 'FACTURA',
            'serie' => 'F001',
            'numero' => '500',
            'proveedor_id' => $this->proveedor->id,
            'almacen_id' => $this->almacen->id,
            'fecha_emision' => now()->toDateString(),
            'moneda_id' => $this->soles->id,
            'tipo_cambio' => 1,
            ...$cabecera,
            'items' => $lineas,
        ]);
    }

    public function test_la_recepcion_de_la_orden_ingresa_el_stock_por_lote(): void
    {
        $orden = $this->orden();
        $this->actingAs($this->usuario);

        // No se puede recibir más de lo pendiente
        $this->recibir($orden, [['cantidad' => 11, 'numero_lote' => 'A']])->assertSessionHasErrors('items.0.cantidad');
        $this->assertSame(0, Recepcion::query()->count());

        // Recepción parcial repartida en dos lotes, con bonificación
        $this->recibir($orden, [
            ['cantidad' => 3, 'bonificacion' => 1, 'numero_lote' => 'a-1'],
            ['cantidad' => 3, 'numero_lote' => 'A-2'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $recepcion = Recepcion::query()->sole();
        $this->assertSame('NI01-000001', $recepcion->numero);
        $this->assertSame('T001-123', $recepcion->guia_remision);
        $this->assertSame('PENDIENTE', $recepcion->estado_facturacion);
        $this->assertSame('PARCIAL', $orden->fresh()->estado);
        $this->assertEquals(6, (float) $orden->detalles()->first()->cantidad_recibida);

        // Lote A-1: (3 + 1) × 100 = 400 unidades por S/ 150 → 0.375; lote A-2: 300 unidades a 0.5
        $a1 = StockLote::query()->whereHas('lote', fn ($l) => $l->where('numero_lote', 'A-1'))->sole();
        $this->assertEquals(400, (float) $a1->cantidad);
        $this->assertEquals(0.375, (float) $a1->costo_unitario);
        $this->assertEquals(700, (float) StockLote::query()->sum('cantidad'));

        $kardex = Kardex::query()->orderByDesc('id')->first();
        $this->assertSame('COMPRA', $kardex->tipo_movimiento);
        $this->assertSame('recepcion', $kardex->documento_type);
        $this->assertSame('NI01-000001', $kardex->documento_ref);
        $this->assertEquals(300, (float) $kardex->saldo_valorizado);

        // El resto completa la orden
        $this->recibir($orden, [['cantidad' => 4, 'numero_lote' => 'A-3']])->assertSessionHasNoErrors();
        $this->assertSame('RECIBIDA', $orden->fresh()->estado);
        $this->recibir($orden, [['cantidad' => 1, 'numero_lote' => 'A-4']])->assertSessionHasErrors('orden_compra_id');
    }

    public function test_la_factura_de_lo_recibido_no_mueve_stock_y_ajusta_el_costo(): void
    {
        $orden = $this->orden();
        $this->actingAs($this->usuario);
        $this->recibir($orden, [['cantidad' => 4, 'numero_lote' => 'L1']])->assertSessionHasNoErrors();
        $linea = Recepcion::query()->sole()->detalles()->sole();

        // Con orden, solo se factura lo recibido
        $this->factura($orden, [[
            'producto_id' => $this->producto->id, 'producto_presentacion_id' => $this->caja->id,
            'cantidad' => 1, 'precio_unitario' => 50, 'numero_lote' => 'X', 'fecha_vencimiento' => now()->addYear()->toDateString(),
        ]])->assertSessionHasErrors('items.0.producto_id');
        $this->factura($orden, [[
            'recepcion_detalle_id' => $linea->id, 'producto_id' => $this->producto->id, 'producto_presentacion_id' => $this->caja->id,
            'cantidad' => 5, 'precio_unitario' => 50,
        ]])->assertSessionHasErrors('items.0.cantidad');

        // Se factura 3 de las 4 cajas a S/ 52 (S/ 6 más que la orden)
        $this->factura($orden, [[
            'recepcion_detalle_id' => $linea->id, 'producto_id' => $this->producto->id, 'producto_presentacion_id' => $this->caja->id,
            'cantidad' => 3, 'precio_unitario' => 52,
        ]])->assertSessionHasNoErrors();

        $compra = Compra::query()->sole();
        $this->assertFalse($compra->ingresa_stock);
        $this->assertEquals(184.08, (float) $compra->total);
        $this->assertEquals(400, (float) StockLote::query()->sole()->cantidad);
        $this->assertSame('PARCIAL', Recepcion::query()->sole()->estado_facturacion);
        $this->assertEquals(3, (float) $linea->fresh()->cantidad_facturada);

        $ajuste = Kardex::query()->where('tipo_movimiento', 'AJUSTE_COSTO')->sole();
        $this->assertEquals(6, (float) $ajuste->costo_total);
        $this->assertEquals(206, (float) $ajuste->saldo_valorizado);
        $this->assertEquals(0, (float) $ajuste->cantidad_entrada + (float) $ajuste->cantidad_salida);

        // Con comprobantes no se puede anular la recepción
        $recepcion = Recepcion::query()->sole();
        $this->post(route('almacen.recepciones.anular', $recepcion))->assertSessionHasErrors('estado');

        // Anular la factura revierte el ajuste y deja todo por facturar
        $this->post(route('compras.comprobantes.anular', $compra))->assertSessionHasNoErrors();
        $this->assertEquals(0, (float) $linea->fresh()->cantidad_facturada);
        $this->assertSame('PENDIENTE', $recepcion->fresh()->estado_facturacion);
        $this->assertEquals(200, (float) Kardex::query()->orderByDesc('id')->first()->saldo_valorizado);

        // Ahora sí se anula la recepción: sale el stock y la orden vuelve a estar pendiente
        $this->post(route('almacen.recepciones.anular', $recepcion), ['motivo' => 'Error de almacén'])->assertSessionHasNoErrors();
        $this->assertSame('ANULADA', $recepcion->fresh()->estado);
        $this->assertEquals(0, (float) StockLote::query()->sole()->cantidad);
        $this->assertSame('APROBADA', $orden->fresh()->estado);
    }

    public function test_pantallas_pdf_bandeja_y_exportacion(): void
    {
        $orden = $this->orden();
        $this->actingAs($this->usuario);

        $this->get(route('almacen.recepciones.create', ['orden' => $orden->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('almacen/recepciones/Formulario')
                ->where('orden.numero', 'OC01-000001')
                ->where('orden.items.0.pendiente', 10)
                ->where('urlOrdenes', route('almacen.recepciones.ordenes')));

        $this->recibir($orden, [['cantidad' => 10, 'numero_lote' => 'L1']]);
        $recepcion = Recepcion::query()->sole();

        $this->get(route('almacen.recepciones.index'))
            ->assertInertia(fn ($page) => $page
                ->component('almacen/recepciones/Index')
                ->where('registros.total', 1)
                ->where('conteo.POR_FACTURAR', 1));
        $this->get(route('almacen.recepciones.show', $recepcion))
            ->assertInertia(fn ($page) => $page
                ->component('almacen/recepciones/Detalle')
                ->where('trazabilidad.recepciones.0.numero', 'NI01-000001'));
        $this->get(route('almacen.recepciones.pdf', $recepcion))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('compras.ordenes_compra.show', $orden))
            ->assertInertia(fn ($page) => $page->where('orden.recepciones.0.numero', 'NI01-000001')->where('orden.recepciones.0.detalles_sum_cantidad', 10));

        // El comprobante con orden se precarga con lo recibido por facturar
        $this->get(route('compras.comprobantes.create', ['orden' => $orden->id]))
            ->assertInertia(fn ($page) => $page
                ->where('urlOrdenes', route('compras.comprobantes.ordenes'))
                ->where('proveedorInicial.id', $this->proveedor->id)
                ->where('orden.items.0.recepcion', 'NI01-000001')
                ->where('orden.items.0.cantidad', 10)
                ->where('orden.items.0.numero_lote', 'L1'));

        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('compras.recepciones_por_facturar', 1));

        $csv = $this->get(route('almacen.recepciones.index', ['exportar' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('NI01-000001', $csv);
        $this->assertStringContainsString('OC01-000001', $csv);
    }

    public function test_selectores_paginados_recuperan_ordenes_antiguas_y_respetan_el_estado(): void
    {
        $orden = $this->orden();
        $url = route('almacen.recepciones.ordenes');
        $facturar = route('compras.comprobantes.ordenes');
        $proveedores = route('compras.comprobantes.proveedores');
        foreach ([$url, $facturar, $proveedores] as $ruta) {
            $this->getJson($ruta)->assertUnauthorized();
        }
        $this->actingAs($this->usuario);
        for ($i = 2; $i <= 301; $i++) {
            $copia = $orden->replicate();
            $copia->numero = sprintf('OC01-%06d', $i);
            $copia->save();
        }
        $this->getJson($url.'?q=20100000001')->assertJsonCount(25, 'data')->assertJsonPath('mas', true);
        $this->getJson($url.'?page=13')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $orden->id);
        $this->getJson($url.'?q=OC01-000001')->assertJsonPath('data.0.id', $orden->id);
        $this->getJson($proveedores.'?q=Sur')->assertJsonPath('data.0.id', $this->proveedor->id);
        $this->getJson($facturar)->assertJsonCount(0, 'data');
        $this->recibir($orden, [['cantidad' => 10, 'numero_lote' => 'L1']])->assertSessionHasNoErrors();
        $this->getJson($url.'?q=OC01-000001')->assertJsonCount(0, 'data');
        $this->getJson($facturar.'?q=Sur')->assertJsonPath('data.0.id', $orden->id);
    }

    public function test_ciclo_completo_de_requerimiento_a_pago_con_recepcion_parcial(): void
    {
        $this->withoutExceptionHandling();
        Serie::create(['tipo_documento' => 'PAGO', 'serie' => 'PG01', 'correlativo' => 0, 'activo' => true]);
        $this->actingAs($this->usuario);
        Serie::create(['tipo_documento' => 'SOLICITUD_COTIZACION', 'serie' => 'SC01', 'correlativo' => 0, 'activo' => true]);
        $fecha = now()->toDateString();
        $producto = ['producto_id' => $this->producto->id, 'producto_presentacion_id' => $this->caja->id];
        $this->post(route('compras.requerimientos.store'), [
            'fecha' => $fecha, 'almacen_id' => $this->almacen->id,
            'items' => [[...$producto, 'cantidad' => 10]],
            'proveedores' => [['proveedor_id' => $this->proveedor->id]],
        ])->assertSessionHasNoErrors();
        $solicitud = SolicitudCotizacion::query()->sole();
        $detalle = $solicitud->detalles()->sole();
        $this->post(route('compras.requerimientos.enviar', $solicitud))->assertSessionHasNoErrors();
        $this->post(route('compras.requerimientos.cotizaciones.store', $solicitud), [
            'fecha' => $fecha, 'proveedor_id' => $this->proveedor->id, 'moneda_id' => $this->soles->id,
            'tipo_cambio' => 1, 'condicion_pago' => 'CREDITO_30',
            'lineas' => [[
                'solicitud_detalle_id' => $detalle->id, 'disponible' => true,
                'producto_presentacion_id' => $this->caja->id, 'cantidad_ofertada' => 10, 'precio_unitario' => 50,
            ]],
        ])->assertSessionHasNoErrors();
        $oferta = $solicitud->cotizaciones()->sole()->detalles()->sole();
        $this->post(route('compras.requerimientos.adjudicar', $solicitud), [
            'selecciones' => [['solicitud_detalle_id' => $detalle->id, 'cotizacion_detalle_id' => $oferta->id]],
        ])->assertSessionHasNoErrors();
        $this->post(route('compras.requerimientos.ordenes.generar', $solicitud), ['fecha' => $fecha])->assertSessionHasNoErrors();
        $orden = OrdenCompra::query()->sole();
        $this->recibir($orden, [['cantidad' => 4, 'numero_lote' => 'PARCIAL']])->assertSessionHasNoErrors();
        $this->assertSame('PARCIAL', $orden->fresh()->estado);
        $this->factura($orden, [[...$producto, 'recepcion_detalle_id' => Recepcion::query()->sole()->detalles()->sole()->id,
            'cantidad' => 4, 'precio_unitario' => 50]])->assertSessionHasNoErrors();
        $compra = Compra::query()->sole();
        $metodo = MetodoPago::create(['nombre' => 'EFECTIVO']);
        $this->post(route('compras.cuentas_pagar.pagar', $compra), [
            'fecha' => $fecha, 'metodo_pago_id' => $metodo->id, 'monto' => $compra->total,
        ])->assertSessionHasNoErrors();
        $this->assertSame('PAGADO', $compra->fresh()->estado_pago);
        $this->assertEquals(400, (float) StockLote::query()->sole()->cantidad);
        $this->getJson(route('compras.comprobantes.ordenes'))->assertJsonCount(0, 'data');
        $this->getJson(route('almacen.recepciones.ordenes'))->assertJsonPath('data.0.id', $orden->id);
    }
}
