<?php

namespace Tests\Feature\Compras;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\StockLote;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use App\Models\Terceros\Proveedor;
use App\Models\Tesoreria\MetodoPago;
use App\Models\Tesoreria\Pago;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComprobantesYPagosTest extends TestCase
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

        $this->usuario = User::factory()->create();
        $this->soles = Moneda::create(['codigo' => 'PEN', 'nombre' => 'Soles', 'simbolo' => 'S/', 'es_base' => true]);
        $this->almacen = Almacen::create(['codigo' => 'ALM01', 'nombre' => 'Principal', 'es_principal' => true]);
        $this->proveedor = Proveedor::create(['numero_documento' => '20100000001', 'razon_social' => 'Droguería Sur', 'dias_credito' => 30, 'moneda_id' => $this->soles->id]);
        $unidad = UnidadMedida::create(['codigo' => 'NIU', 'nombre' => 'Unidad']);
        $cajaUm = UnidadMedida::create(['codigo' => 'BX', 'nombre' => 'Caja']);
        $this->producto = Producto::create(['codigo' => 'P001', 'nombre' => 'Amoxicilina 500mg', 'unidad_minima_id' => $unidad->id]);
        ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $unidad->id, 'nombre' => 'Unidad', 'factor' => 1]);
        $this->caja = ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $cajaUm->id, 'nombre' => 'Caja x 100', 'factor' => 100, 'es_compra' => true]);
        Serie::create(['tipo_documento' => 'PAGO', 'serie' => 'PG01', 'correlativo' => 0, 'activo' => true]);
        Serie::create(['tipo_documento' => 'ORDEN_COMPRA', 'serie' => 'OC01', 'correlativo' => 0, 'activo' => true]);
    }

    private function orden(float $cantidad = 10): OrdenCompra
    {
        $orden = OrdenCompra::create([
            'serie_id' => Serie::query()->where('serie', 'OC01')->value('id'),
            'numero' => 'OC01-000001',
            'fecha' => now()->toDateString(),
            'proveedor_id' => $this->proveedor->id,
            'almacen_id' => $this->almacen->id,
            'moneda_id' => $this->soles->id,
            'condicion_pago' => 'CREDITO_30',
            'subtotal' => $cantidad * 50,
            'igv' => $cantidad * 9,
            'total' => $cantidad * 59,
            'estado' => 'APROBADA',
        ]);
        $orden->detalles()->create([
            'producto_id' => $this->producto->id,
            'producto_presentacion_id' => $this->caja->id,
            'cantidad' => $cantidad,
            'precio_unitario' => 50,
            'subtotal' => $cantidad * 50,
        ]);

        return $orden;
    }

    private function datos(array $linea = [], array $cabecera = []): array
    {
        return [
            'tipo_comprobante' => 'FACTURA',
            'serie' => 'f001',
            'numero' => '123',
            'proveedor_id' => $this->proveedor->id,
            'almacen_id' => $this->almacen->id,
            'fecha_emision' => now()->toDateString(),
            'fecha_vencimiento_pago' => now()->addDays(30)->toDateString(),
            'moneda_id' => $this->soles->id,
            'tipo_cambio' => 1,
            ...$cabecera,
            'items' => [[
                'producto_id' => $this->producto->id,
                'producto_presentacion_id' => $this->caja->id,
                'cantidad' => 4,
                'bonificacion' => 1,
                'precio_unitario' => 50,
                'descuento' => 0,
                'numero_lote' => 'l-2026a',
                'fecha_vencimiento' => now()->addYear()->toDateString(),
                ...$linea,
            ]],
        ];
    }

    public function test_registra_comprobante_desde_orden_e_ingresa_stock(): void
    {
        $orden = $this->orden();
        $detalleOrden = $orden->detalles()->first();

        $this->actingAs($this->usuario)
            ->post(route('compras.comprobantes.store'), $this->datos(
                ['orden_compra_detalle_id' => $detalleOrden->id],
                ['orden_compra_id' => $orden->id],
            ))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $compra = Compra::query()->sole();
        $this->assertSame('F001', $compra->serie);
        $this->assertEquals(200, (float) $compra->subtotal);
        $this->assertEquals(236, (float) $compra->total);
        $this->assertEquals(236, (float) $compra->saldo);
        $this->assertSame('PENDIENTE', $compra->estado_pago);

        // (4 cajas + 1 de bonificación) × 100 unidades, costo = 200 / 500
        $stock = StockLote::query()->sole();
        $this->assertEquals(500, (float) $stock->cantidad);
        $this->assertEquals(0.4, (float) $stock->costo_unitario);
        $this->assertSame('L-2026A', $stock->lote->numero_lote);

        $kardex = Kardex::query()->sole();
        $this->assertSame('COMPRA', $kardex->tipo_movimiento);
        $this->assertEquals(500, (float) $kardex->saldo_cantidad);
        $this->assertEquals(200, (float) $kardex->saldo_valorizado);

        $this->assertEquals(4, (float) $detalleOrden->fresh()->cantidad_recibida);
        $this->assertSame('PARCIAL', $orden->fresh()->estado);
    }

    public function test_no_permite_recibir_mas_de_lo_pendiente_ni_duplicar_comprobante(): void
    {
        $orden = $this->orden(3);
        $detalleOrden = $orden->detalles()->first();

        $this->actingAs($this->usuario)
            ->post(route('compras.comprobantes.store'), $this->datos(
                ['orden_compra_detalle_id' => $detalleOrden->id],
                ['orden_compra_id' => $orden->id],
            ))
            ->assertSessionHasErrors('items.0.cantidad');
        $this->assertSame(0, Compra::query()->count());

        $this->post(route('compras.comprobantes.store'), $this->datos(['cantidad' => 3, 'orden_compra_detalle_id' => $detalleOrden->id], ['orden_compra_id' => $orden->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame('RECIBIDA', $orden->fresh()->estado);

        $this->post(route('compras.comprobantes.store'), $this->datos())
            ->assertSessionHasErrors('numero');
    }

    public function test_pago_a_cuenta_cancelacion_y_anulacion_de_pago(): void
    {
        $metodo = MetodoPago::create(['nombre' => 'TRANSFERENCIA', 'requiere_referencia' => true]);
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos());
        $compra = Compra::query()->sole();

        // Exige N° de operación y no permite pagar más del saldo
        $this->post(route('compras.cuentas_pagar.pagar', $compra), ['fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id, 'monto' => 100])
            ->assertSessionHasErrors('referencia');
        $this->post(route('compras.cuentas_pagar.pagar', $compra), ['fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id, 'referencia' => 'OP1', 'monto' => 999])
            ->assertSessionHasErrors('monto');

        $this->post(route('compras.cuentas_pagar.pagar', $compra), ['fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id, 'referencia' => 'OP1', 'monto' => 100])
            ->assertSessionHasNoErrors();
        $compra->refresh();
        $this->assertEquals(136, (float) $compra->saldo);
        $this->assertSame('PARCIAL', $compra->estado_pago);

        $this->post(route('compras.cuentas_pagar.pagar', $compra), ['fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id, 'referencia' => 'OP2', 'monto' => 136])
            ->assertSessionHasNoErrors();
        $compra->refresh();
        $this->assertEquals(0, (float) $compra->saldo);
        $this->assertSame('PAGADO', $compra->estado_pago);
        $this->assertSame(['PG01-000001', 'PG01-000002'], Pago::query()->orderBy('id')->pluck('numero')->all());

        // Con pagos vigentes no se puede anular el comprobante
        $this->post(route('compras.comprobantes.anular', $compra))->assertSessionHasErrors('estado');

        $pago = Pago::query()->where('numero', 'PG01-000002')->sole();
        $this->post(route('compras.pagos.anular', $pago))->assertSessionHasNoErrors();
        $compra->refresh();
        $this->assertSame('ANULADO', $pago->fresh()->estado);
        $this->assertEquals(136, (float) $compra->saldo);
        $this->assertSame('PARCIAL', $compra->estado_pago);
    }

    public function test_anular_comprobante_retira_stock_y_devuelve_cantidad_a_la_orden(): void
    {
        $orden = $this->orden();
        $detalleOrden = $orden->detalles()->first();
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos(
            ['orden_compra_detalle_id' => $detalleOrden->id],
            ['orden_compra_id' => $orden->id],
        ));
        $compra = Compra::query()->sole();

        $this->post(route('compras.comprobantes.anular', $compra))->assertSessionHasNoErrors();

        $compra->refresh();
        $this->assertSame('ANULADA', $compra->estado);
        $this->assertEquals(0, (float) $compra->saldo);
        $this->assertEquals(0, (float) StockLote::query()->sole()->cantidad);
        $this->assertSame('ANULACION', Kardex::query()->orderByDesc('id')->first()->tipo_movimiento);
        $this->assertEquals(0, (float) $detalleOrden->fresh()->cantidad_recibida);
        $this->assertSame('APROBADA', $orden->fresh()->estado);
    }

    public function test_nota_de_venta_se_registra_sin_igv_y_mensajes_en_espanol(): void
    {
        $this->actingAs($this->usuario)
            ->post(route('compras.comprobantes.store'), $this->datos([], ['tipo_comprobante' => 'NOTA_VENTA']))
            ->assertSessionHasNoErrors();

        $compra = Compra::query()->sole();
        $this->assertEquals(0, (float) $compra->igv);
        $this->assertEquals(200, (float) $compra->total);

        $this->post(route('compras.comprobantes.store'), $this->datos(['numero_lote' => ''], ['tipo_comprobante' => 'XYZ', 'numero' => '124']))
            ->assertSessionHasErrors([
                'tipo_comprobante' => 'El tipo de comprobante seleccionado no es válido.',
                'items.0.numero_lote' => 'El campo lote es obligatorio.',
            ]);
    }

    public function test_contadores_y_totales_respetan_los_filtros(): void
    {
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos());
        $this->post(route('compras.comprobantes.store'), $this->datos([], ['numero' => '200', 'fecha_emision' => now()->subDays(60)->toDateString()]));

        // Por defecto (30 días) solo cuenta y suma el comprobante reciente
        $this->get(route('compras.comprobantes.index'))
            ->assertInertia(fn ($page) => $page
                ->where('conteo.REGISTRADA', 1)
                ->where('totales.0.codigo', 'PEN')
                ->where('totales.0.documentos', 1)
                ->where('totales.0.total', 236));

        $this->post(route('filtros.guardar'), ['url' => '/compras/comprobantes', 'filtros' => ['desde' => '', 'hasta' => '']]);
        $this->get(route('compras.comprobantes.index'))
            ->assertInertia(fn ($page) => $page->where('conteo.REGISTRADA', 2)->where('totales.0.total', 472));

        $this->get(route('compras.cuentas_pagar.index'))
            ->assertInertia(fn ($page) => $page->where('conteo.pendientes', 1)->where('totales.0.saldo', 236));
    }

    public function test_detalle_y_anulacion_de_orden_de_compra(): void
    {
        $orden = $this->orden();
        $detalleOrden = $orden->detalles()->first();

        $this->actingAs($this->usuario)
            ->get(route('compras.ordenes_compra.show', $orden))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('compras/ordenes/Detalle')
                ->where('orden.numero', 'OC01-000001')
                ->where('trazabilidad.ordenes.0.numero', 'OC01-000001'));

        // Con mercadería recibida no se puede anular
        $this->post(route('compras.comprobantes.store'), $this->datos(['orden_compra_detalle_id' => $detalleOrden->id], ['orden_compra_id' => $orden->id]));
        $this->post(route('compras.ordenes_compra.anular', $orden))->assertSessionHasErrors('estado');

        $this->post(route('compras.comprobantes.anular', Compra::query()->sole()));
        $this->post(route('compras.ordenes_compra.anular', $orden), ['motivo' => 'Sin stock'])->assertSessionHasNoErrors();
        $this->assertSame('ANULADA', $orden->fresh()->estado);
        $this->assertStringContainsString('Anulada: Sin stock', $orden->fresh()->observacion);
    }

    public function test_bandeja_del_dashboard_y_contadores_del_sidebar(): void
    {
        $orden = $this->orden();
        $orden->update(['fecha_entrega' => now()->subDays(2)->toDateString()]);
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos([], [
            'fecha_emision' => now()->subDays(40)->toDateString(),
            'fecha_vencimiento_pago' => now()->subDays(10)->toDateString(),
        ]));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('compras.ordenes_entrega_vencida', 1)
                ->where('compras.ordenes_por_recibir', 1)
                ->where('compras.cuentas_vencidas.documentos', 1)
                ->where('compras.cuentas_vencidas.montos.0.saldo', 236)
                ->where('pendientes.ordenes_entrega_vencida', 1)
                ->where('pendientes.cuentas_vencidas', 1));

        $this->get(route('compras.ordenes_compra.index', ['entrega' => 'vencida', 'desde' => '', 'hasta' => '']))
            ->assertInertia(fn ($page) => $page->where('registros.total', 1)->where('filtros.entrega', 'vencida'));
        $this->get(route('compras.ordenes_compra.index', ['estado' => 'POR_RECIBIR', 'desde' => '', 'hasta' => '']))
            ->assertInertia(fn ($page) => $page->where('registros.total', 1));
    }

    public function test_constancia_de_pago_en_pdf(): void
    {
        $metodo = MetodoPago::create(['nombre' => 'EFECTIVO']);
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos());
        $this->post(route('compras.cuentas_pagar.pagar', Compra::query()->sole()), ['fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id, 'monto' => 100]);

        $this->get(route('compras.pagos.pdf', Pago::query()->sole()))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_listados_usan_por_defecto_los_ultimos_30_dias(): void
    {
        $this->actingAs($this->usuario)
            ->get(route('compras.comprobantes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filtros.desde', now()->subDays(30)->toDateString())
                ->where('filtros.hasta', now()->toDateString()));

        // Una fecha vaciada por el usuario queda sin límite
        $this->post(route('filtros.guardar'), ['url' => '/compras/ordenes-compra', 'filtros' => ['desde' => '', 'hasta' => '']]);
        $this->get(route('compras.ordenes_compra.index'))
            ->assertInertia(fn ($page) => $page->where('filtros.desde', '')->where('filtros.hasta', ''));

        $this->get(route('compras.cuentas_pagar.index'))->assertOk();
        $this->get(route('compras.comprobantes.create'))->assertOk();
    }

    public function test_pago_multiple_reparte_entre_comprobantes_del_mismo_proveedor(): void
    {
        $metodo = MetodoPago::create(['nombre' => 'EFECTIVO']);
        $this->actingAs($this->usuario);
        $this->post(route('compras.comprobantes.store'), $this->datos([], ['numero' => '1']))->assertSessionHasNoErrors();
        $this->post(route('compras.comprobantes.store'), $this->datos(['numero_lote' => 'L2'], ['numero' => '2']))->assertSessionHasNoErrors();
        [$a, $b] = Compra::query()->orderBy('id')->get()->all();

        // Un monto que supera el saldo de un comprobante se rechaza con el error en su línea
        $this->post(route('compras.cuentas_pagar.pagar_varios'), [
            'fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id,
            'aplicaciones' => [['compra_id' => $a->id, 'monto' => 236], ['compra_id' => $b->id, 'monto' => 300]],
        ])->assertSessionHasErrors('aplicaciones.1.monto');
        $this->assertSame(0, Pago::query()->count());

        // Un solo pago: cancela el primero y deja a cuenta el segundo; las líneas en 0 se ignoran
        $this->post(route('compras.cuentas_pagar.pagar_varios'), [
            'fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id,
            'aplicaciones' => [['compra_id' => $a->id, 'monto' => 236], ['compra_id' => $b->id, 'monto' => 36]],
        ])->assertSessionHasNoErrors();

        $pago = Pago::query()->sole();
        $this->assertEquals(272, (float) $pago->monto);
        $this->assertSame(2, $pago->aplicaciones()->count());
        $this->assertSame('PAGADO', $a->fresh()->estado_pago);
        $this->assertEquals(200, (float) $b->fresh()->saldo);
        $this->assertSame('PARCIAL', $b->fresh()->estado_pago);

        // Anular el pago devuelve el saldo a los dos comprobantes
        $this->post(route('compras.pagos.anular', $pago))->assertSessionHasNoErrors();
        $this->assertEquals(236, (float) $a->fresh()->saldo);
        $this->assertSame('PENDIENTE', $b->fresh()->estado_pago);

        // No se mezclan proveedores
        $otro = Proveedor::create(['numero_documento' => '20100000002', 'razon_social' => 'Otro', 'moneda_id' => $this->soles->id]);
        $this->post(route('compras.comprobantes.store'), $this->datos(['numero_lote' => 'L3'], ['numero' => '3', 'proveedor_id' => $otro->id]));
        $c = Compra::query()->where('proveedor_id', $otro->id)->sole();
        $this->post(route('compras.cuentas_pagar.pagar_varios'), [
            'fecha' => now()->toDateString(), 'metodo_pago_id' => $metodo->id,
            'aplicaciones' => [['compra_id' => $a->id, 'monto' => 10], ['compra_id' => $c->id, 'monto' => 10]],
        ])->assertSessionHasErrors('aplicaciones');
    }

    public function test_lotes_existentes_y_verificacion_de_duplicado(): void
    {
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos([], ['numero' => '123']));

        $this->getJson(route('compras.comprobantes.lotes', ['producto_id' => $this->producto->id]))
            ->assertOk()
            ->assertJsonPath('0.numero_lote', 'L-2026A')
            ->assertJsonPath('0.fecha_vencimiento', now()->addYear()->toDateString());

        $consulta = ['proveedor_id' => $this->proveedor->id, 'tipo_comprobante' => 'FACTURA', 'serie' => 'f001'];
        // "00000123" es el mismo número que "123"
        $this->getJson(route('compras.comprobantes.existe', [...$consulta, 'numero' => '00000123']))
            ->assertJsonPath('existe', true);
        $this->getJson(route('compras.comprobantes.existe', [...$consulta, 'numero' => '124']))
            ->assertJsonPath('existe', false);
        $this->post(route('compras.comprobantes.store'), $this->datos(['numero_lote' => 'X'], ['numero' => '00000123']))
            ->assertSessionHasErrors('numero');
    }

    public function test_exporta_los_listados_de_compras_a_csv(): void
    {
        $this->actingAs($this->usuario)->post(route('compras.comprobantes.store'), $this->datos());

        $csv = $this->get(route('compras.comprobantes.index', ['exportar' => 'csv']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $lineas = array_values(array_filter(explode("\n", ltrim($csv, "\xEF\xBB\xBF"))));
        $this->assertStringStartsWith('Tipo,Comprobante,Emisión', $lineas[0]);
        $this->assertCount(2, $lineas);
        $this->assertStringContainsString('F001-123', $lineas[1]);
        $this->assertStringContainsString('Droguería Sur', $lineas[1]);

        // Respeta los filtros guardados del listado
        $this->post(route('filtros.guardar'), ['url' => '/compras/comprobantes', 'filtros' => ['q' => 'no-existe']]);
        $filtrado = $this->get(route('compras.comprobantes.index', ['exportar' => 'csv']))->streamedContent();
        $this->assertCount(1, array_filter(explode("\n", $filtrado)));

        $cxp = $this->get(route('compras.cuentas_pagar.index', ['exportar' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('236.00', $cxp);

        foreach (['compras.requerimientos.index', 'compras.cotizaciones.index', 'compras.ordenes_compra.index'] as $ruta) {
            $contenido = $this->get(route($ruta, ['exportar' => 'csv']))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8')
                ->streamedContent();
            $this->assertNotSame('', trim($contenido, "\xEF\xBB\xBF\n"), $ruta);
        }
    }
}
