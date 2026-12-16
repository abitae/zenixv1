<?php

namespace Tests\Feature\Almacen;

use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\AjusteInventario;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\Inventario\Transferencia;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use App\Models\Terceros\Proveedor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferenciasYAjustesTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private User $supervisor;

    private Moneda $soles;

    private Almacen $principal;

    private Almacen $sucursal;

    private Proveedor $proveedor;

    private Producto $producto;

    private ProductoPresentacion $unidad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->usuario = User::factory()->administrador()->create();
        $this->supervisor = User::factory()->administrador()->create();
        $this->soles = Moneda::create(['codigo' => 'PEN', 'nombre' => 'Soles', 'simbolo' => 'S/', 'es_base' => true]);
        $this->principal = Almacen::create(['codigo' => 'ALM01', 'nombre' => 'Principal', 'es_principal' => true]);
        $this->sucursal = Almacen::create(['codigo' => 'ALM02', 'nombre' => 'Sucursal']);
        Serie::create(['almacen_id' => $this->principal->id, 'tipo_documento' => 'TRANSFERENCIA', 'serie' => 'TR01', 'correlativo' => 0, 'activo' => true]);
        Serie::create(['tipo_documento' => 'AJUSTE', 'serie' => 'AJ00', 'correlativo' => 0, 'activo' => true]);
        $this->proveedor = Proveedor::create(['numero_documento' => '20100000001', 'razon_social' => 'Droguería Sur', 'moneda_id' => $this->soles->id]);
        $um = UnidadMedida::create(['codigo' => 'NIU', 'nombre' => 'Unidad']);
        $this->producto = Producto::create(['codigo' => 'P001', 'nombre' => 'Amoxicilina 500mg', 'unidad_minima_id' => $um->id]);
        $this->unidad = ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $um->id, 'nombre' => 'Unidad', 'factor' => 1, 'es_compra' => true]);
    }

    /** Compra directa que deja stock del lote en el almacén. */
    private function comprar(Almacen $almacen, float $cantidad, float $precio, string $lote, string $numero): Lote
    {
        $this->post(route('compras.comprobantes.store'), [
            'tipo_comprobante' => 'NOTA_VENTA',
            'serie' => 'N001',
            'numero' => $numero,
            'proveedor_id' => $this->proveedor->id,
            'almacen_id' => $almacen->id,
            'fecha_emision' => now()->toDateString(),
            'moneda_id' => $this->soles->id,
            'tipo_cambio' => 1,
            'items' => [[
                'producto_id' => $this->producto->id,
                'producto_presentacion_id' => $this->unidad->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
                'numero_lote' => $lote,
                'fecha_vencimiento' => now()->addYear()->toDateString(),
            ]],
        ])->assertSessionHasNoErrors();

        return Lote::query()->where('numero_lote', $lote)->firstOrFail();
    }

    private function stock(Almacen $almacen, Lote $lote): float
    {
        return (float) StockLote::query()->where('almacen_id', $almacen->id)->where('lote_id', $lote->id)->value('cantidad');
    }

    public function test_transferencia_despacho_y_recepcion_con_faltante(): void
    {
        $this->actingAs($this->usuario);
        $lote = $this->comprar($this->principal, 100, 2, 'L1', '1');

        // Borrador: no mueve stock; se puede editar
        $this->post(route('almacen.transferencias.store'), [
            'almacen_origen_id' => $this->principal->id,
            'almacen_destino_id' => $this->sucursal->id,
            'items' => [['lote_id' => $lote->id, 'cantidad' => 30]],
        ])->assertSessionHasNoErrors();
        $transferencia = Transferencia::query()->firstOrFail();
        $this->assertSame('BORRADOR', $transferencia->estado);
        $this->assertSame('TR01-000001', $transferencia->numero);
        $this->assertSame(100.0, $this->stock($this->principal, $lote));

        $this->get(route('almacen.transferencias.edit', $transferencia))->assertOk()
            ->assertInertia(fn ($page) => $page->component('almacen/transferencias/Formulario')
                ->where('transferencia.items.0.lotes.0.disponible', fn ($v) => (float) $v === 100.0));

        $this->put(route('almacen.transferencias.update', $transferencia), [
            'almacen_origen_id' => $this->principal->id,
            'almacen_destino_id' => $this->sucursal->id,
            'despachar' => true,
            'items' => [['lote_id' => $lote->id, 'cantidad' => 40]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('almacen.transferencias.show', $transferencia));

        $this->assertSame('EN_TRANSITO', $transferencia->fresh()->estado);
        $this->assertSame(60.0, $this->stock($this->principal, $lote));
        $this->assertSame(0.0, $this->stock($this->sucursal, $lote));
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('pendientes.transferencias_en_transito', 1)
            ->where('almacen.transferencias_en_transito', 1));

        // Ya despachada no se edita
        $this->get(route('almacen.transferencias.edit', $transferencia))->assertRedirect(route('almacen.transferencias.show', $transferencia));

        // Llegan 38 de 40: el faltante queda registrado
        $linea = $transferencia->detalles()->firstOrFail();
        $this->post(route('almacen.transferencias.recibir', $transferencia), ['recibido' => [$linea->id => 38], 'observacion' => '2 rotas'])
            ->assertSessionHasNoErrors();

        $transferencia->refresh();
        $this->assertSame('RECIBIDA', $transferencia->estado);
        $this->assertSame($this->usuario->id, $transferencia->recibido_por);
        $this->assertEquals(38, (float) $linea->fresh()->cantidad_recibida);
        $this->assertSame(38.0, $this->stock($this->sucursal, $lote));
        $entrada = Kardex::query()->where('tipo_movimiento', 'TRANSF_ENTRADA')->firstOrFail();
        $this->assertEquals(2, (float) $entrada->costo_unitario);

        // El kardex enlaza al documento
        $this->get(route('almacen.kardex.index', ['producto_id' => $this->producto->id, 'desde' => '']))
            ->assertInertia(fn ($page) => $page->where('registros.data', fn ($filas) => collect($filas)
                ->contains(fn ($k) => $k['documento_url'] === route('almacen.transferencias.show', $transferencia))));

        $this->get(route('almacen.transferencias.show', $transferencia))->assertOk()
            ->assertInertia(fn ($page) => $page->component('almacen/transferencias/Detalle')->where('transferencia.estado', 'RECIBIDA'));
        $this->get(route('almacen.transferencias.index', ['estado' => 'RECIBIDA']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('registros.total', 1)->where('conteo.RECIBIDA', 1));
        $this->get(route('almacen.transferencias.pdf', $transferencia))->assertOk()->assertHeader('content-type', 'application/pdf');
        $csv = $this->get(route('almacen.transferencias.index', ['exportar' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('TR01-000001', $csv);
    }

    public function test_anular_transferencia_en_transito_devuelve_al_origen(): void
    {
        $this->actingAs($this->usuario);
        $lote = $this->comprar($this->principal, 50, 2, 'L1', '1');

        $this->post(route('almacen.transferencias.store'), [
            'almacen_origen_id' => $this->principal->id,
            'almacen_destino_id' => $this->sucursal->id,
            'despachar' => true,
            'items' => [['lote_id' => $lote->id, 'cantidad' => 50]],
        ])->assertSessionHasNoErrors();
        $transferencia = Transferencia::query()->firstOrFail();
        $this->assertSame(0.0, $this->stock($this->principal, $lote));

        $this->post(route('almacen.transferencias.anular', $transferencia), ['motivo' => 'Error de destino'])->assertSessionHasNoErrors();

        $this->assertSame('ANULADA', $transferencia->fresh()->estado);
        $this->assertSame(50.0, $this->stock($this->principal, $lote));
        $this->post(route('almacen.transferencias.recibir', $transferencia))->assertSessionHasErrors('estado');
    }

    public function test_solo_se_transfieren_lotes_liberados_vigentes_y_disponibles(): void
    {
        $this->actingAs($this->usuario);
        $lote = $this->comprar($this->principal, 20, 2, 'L1', '1');
        $datos = fn (float $cantidad, ?int $destino = null) => [
            'almacen_origen_id' => $this->principal->id,
            'almacen_destino_id' => $destino ?? $this->sucursal->id,
            'items' => [['lote_id' => $lote->id, 'cantidad' => $cantidad]],
        ];

        $this->post(route('almacen.transferencias.store'), $datos(25))->assertSessionHasErrors('items.0.cantidad');
        $this->post(route('almacen.transferencias.store'), $datos(5, $this->principal->id))->assertSessionHasErrors('almacen_destino_id');
        $this->post(route('almacen.transferencias.store'), [...$datos(5), 'items' => [
            ['lote_id' => $lote->id, 'cantidad' => 2], ['lote_id' => $lote->id, 'cantidad' => 3],
        ]])->assertSessionHasErrors('items.1.lote_id');

        StockLote::query()->update(['cantidad_reservada' => 18]);
        $this->post(route('almacen.transferencias.store'), $datos(5))->assertSessionHasErrors('items.0.cantidad');
        StockLote::query()->update(['cantidad_reservada' => 0]);

        $lote->update(['estado' => 'CUARENTENA']);
        $this->post(route('almacen.transferencias.store'), $datos(5))->assertSessionHasErrors('items.0.cantidad');

        $lote->update(['estado' => 'LIBERADO', 'fecha_vencimiento' => now()->subDay()]);
        $this->post(route('almacen.transferencias.store'), $datos(5))->assertSessionHasErrors('items.0.cantidad');

        $this->assertSame(0, Transferencia::query()->count());
    }

    public function test_ajuste_de_merma_lo_aprueba_otra_persona(): void
    {
        $this->actingAs($this->usuario);
        $lote = $this->comprar($this->principal, 40, 2.5, 'L1', '1');

        // No se puede retirar más de lo que hay
        $this->post(route('almacen.ajustes.store'), [
            'almacen_id' => $this->principal->id,
            'motivo' => 'MERMA',
            'items' => [['lote_id' => $lote->id, 'diferencia' => -41]],
        ])->assertSessionHasErrors('items.0.diferencia');
        $this->post(route('almacen.ajustes.store'), [
            'almacen_id' => $this->principal->id,
            'motivo' => 'MERMA',
            'items' => [['lote_id' => $lote->id, 'diferencia' => 5]],
        ])->assertSessionHasErrors('items.0.diferencia');

        $this->post(route('almacen.ajustes.store'), [
            'almacen_id' => $this->principal->id,
            'motivo' => 'MERMA',
            'observacion' => 'Humedad',
            'items' => [['lote_id' => $lote->id, 'diferencia' => -4]],
        ])->assertSessionHasNoErrors();
        $ajuste = AjusteInventario::query()->firstOrFail();
        $this->assertSame('BORRADOR', $ajuste->estado);
        $this->assertSame(40.0, $this->stock($this->principal, $lote));
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('pendientes.ajustes_por_aprobar', 1));

        // Quien lo registró no puede aprobarlo
        $this->post(route('almacen.ajustes.aprobar', $ajuste))->assertSessionHasErrors('estado');
        $this->assertSame(40.0, $this->stock($this->principal, $lote));

        $this->actingAs($this->supervisor)->post(route('almacen.ajustes.aprobar', $ajuste))->assertSessionHasNoErrors();
        $ajuste->refresh();
        $this->assertSame('APROBADO', $ajuste->estado);
        $this->assertSame($this->supervisor->id, $ajuste->aprobado_por);
        $this->assertSame(36.0, $this->stock($this->principal, $lote));
        $salida = Kardex::query()->where('tipo_movimiento', 'AJUSTE_SALIDA')->firstOrFail();
        $this->assertEquals(2.5, (float) $salida->costo_unitario);
        $this->assertSame('ajuste_inventario', $salida->documento_type);

        // Aprobado: no se anula ni se vuelve a aprobar
        $this->post(route('almacen.ajustes.anular', $ajuste))->assertSessionHasErrors('estado');
        $this->post(route('almacen.ajustes.aprobar', $ajuste))->assertSessionHasErrors('estado');

        $this->get(route('almacen.ajustes.show', $ajuste))->assertOk()
            ->assertInertia(fn ($page) => $page->component('almacen/ajustes/Detalle')->where('ajuste.estado', 'APROBADO'));
        $this->get(route('almacen.ajustes.index', ['motivo' => 'MERMA']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('registros.total', 1)
                ->where('registros.data.0.salidas', fn ($v) => (float) $v === 4.0)
                ->where('registros.data.0.valor', fn ($v) => (float) $v === -10.0));
        $this->get(route('almacen.ajustes.pdf', $ajuste))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('almacen.kardex.index', ['producto_id' => $this->producto->id, 'desde' => '']))
            ->assertInertia(fn ($page) => $page->where('registros.data', fn ($filas) => collect($filas)
                ->contains(fn ($k) => $k['documento_url'] === route('almacen.ajustes.show', $ajuste))));
    }

    public function test_inventario_inicial_crea_el_lote_con_su_costo(): void
    {
        $this->actingAs($this->usuario)->post(route('almacen.ajustes.store'), [
            'almacen_id' => $this->sucursal->id,
            'motivo' => 'INVENTARIO_INICIAL',
            'items' => [[
                'producto_id' => $this->producto->id,
                'numero_lote' => 'ini-01',
                'fecha_vencimiento' => now()->addMonths(8)->toDateString(),
                'diferencia' => 12,
                'costo_unitario' => 1.75,
            ]],
        ])->assertSessionHasNoErrors();

        $lote = Lote::query()->where('numero_lote', 'INI-01')->firstOrFail();
        $this->assertSame('LIBERADO', $lote->estado);
        $this->assertSame(0.0, $this->stock($this->sucursal, $lote));

        $this->actingAs($this->supervisor)->post(route('almacen.ajustes.aprobar', AjusteInventario::query()->firstOrFail()))->assertSessionHasNoErrors();

        $this->assertSame(12.0, $this->stock($this->sucursal, $lote));
        $entrada = Kardex::query()->where('tipo_movimiento', 'AJUSTE_ENTRADA')->firstOrFail();
        $this->assertEquals(1.75, (float) $entrada->costo_unitario);
    }

    public function test_inventario_fisico_ajusta_la_diferencia_y_borrador_se_anula(): void
    {
        $this->actingAs($this->usuario);
        $l1 = $this->comprar($this->principal, 30, 2, 'L1', '1');
        $l2 = $this->comprar($this->principal, 10, 3, 'L2', '2');

        $this->getJson(route('almacen.lotes.con-stock', ['almacen_id' => $this->principal->id]))
            ->assertOk()->assertJsonCount(2)->assertJsonPath('0.producto.codigo', 'P001');
        $this->get(route('almacen.ajustes.hoja-conteo', ['almacen_id' => $this->principal->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // Contado: L1 27 (faltan 3), L2 12 (sobran 2)
        $this->post(route('almacen.ajustes.store'), [
            'almacen_id' => $this->principal->id,
            'motivo' => 'INVENTARIO_FISICO',
            'items' => [
                ['lote_id' => $l1->id, 'cantidad_fisica' => 27],
                ['lote_id' => $l2->id, 'cantidad_fisica' => 12],
            ],
        ])->assertSessionHasNoErrors();
        $ajuste = AjusteInventario::query()->firstOrFail();
        $this->assertEqualsCanonicalizing([-3.0, 2.0], $ajuste->detalles->map(fn ($d) => (float) $d->diferencia)->all());

        $this->actingAs($this->supervisor)->post(route('almacen.ajustes.aprobar', $ajuste))->assertSessionHasNoErrors();
        $this->assertSame(27.0, $this->stock($this->principal, $l1));
        $this->assertSame(12.0, $this->stock($this->principal, $l2));

        // Un borrador se anula sin mover stock
        $this->post(route('almacen.ajustes.store'), [
            'almacen_id' => $this->principal->id,
            'motivo' => 'ROTURA',
            'items' => [['lote_id' => $l1->id, 'diferencia' => -1]],
        ])->assertSessionHasNoErrors();
        $borrador = AjusteInventario::query()->where('estado', 'BORRADOR')->firstOrFail();
        $this->post(route('almacen.ajustes.anular', $borrador), ['motivo' => 'Duplicado'])->assertSessionHasNoErrors();
        $this->assertSame('ANULADO', $borrador->fresh()->estado);
        $this->assertSame(27.0, $this->stock($this->principal, $l1));
    }
}
