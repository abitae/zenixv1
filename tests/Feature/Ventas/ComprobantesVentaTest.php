<?php

namespace Tests\Feature\Ventas;

use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\Ventas\PedidoVentaReserva;
use App\Models\Ventas\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComprobantesVentaTest extends TestCase
{
    use PreparaVentas;
    use RefreshDatabase;

    private Lote $primero;

    private Lote $segundo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararVentas();
        $this->segundo = $this->stock('L-200', 200, 100, 6);
        $this->primero = $this->stock('L-060', 60, 30, 5);
    }

    private function ultima(): Venta
    {
        return Venta::query()->latest('id')->firstOrFail();
    }

    public function test_factura_parcial_y_total_del_pedido_consume_la_reserva_con_kardex_y_costo_congelado(): void
    {
        $pedido = $this->crearPedido(5);
        $this->aprobar($pedido)->assertSessionHasNoErrors();
        $linea = $pedido->detalles()->firstOrFail();

        // Pedido en borrador o con más de lo pendiente: rechazado
        $this->facturarPedido($pedido, [$linea->id => 6])->assertSessionHasErrors('items.0.cantidad');

        $this->facturarPedido($pedido, [$linea->id => 2])->assertSessionHasNoErrors();
        $factura = $this->ultima();
        $this->assertSame('F001-000001', $factura->numero_completo);
        $this->assertSame($pedido->id, $factura->pedido_id);
        $this->assertSame($this->empresa->id, $factura->cliente_id);
        $this->assertEquals(236.00, (float) $factura->total);
        $this->assertEquals(236.00, (float) $factura->saldo);
        $this->assertSame('PENDIENTE', $factura->estado_pago);
        $detalle = $factura->detalles()->sole();
        $this->assertSame($this->primero->id, $detalle->lote_id);
        $this->assertEquals(20.0, (float) $detalle->cantidad_unidades);
        $this->assertSame($linea->id, $detalle->pedido_detalle_id);
        $kardex = Kardex::query()->where('tipo_movimiento', 'VENTA')->sole();
        $this->assertEquals((float) $kardex->costo_unitario, (float) $detalle->costo_unitario);
        $this->assertEquals(20.0, (float) $kardex->cantidad_salida);
        $this->assertSame('venta', $kardex->documento_type);
        $this->assertEquals(round(20 * (float) $kardex->costo_unitario, 2), (float) $factura->costo_total);

        $this->assertEquals(10.0, (float) $this->stockLote($this->primero)->cantidad);
        $this->assertEquals(10.0, (float) $this->stockLote($this->primero)->cantidad_reservada);
        $this->assertSame('PARCIAL', $pedido->refresh()->estado);
        $this->assertEquals(2.0, (float) $linea->refresh()->cantidad_atendida);

        $this->facturarPedido($pedido, [$linea->id => 3], 'BOLETA')->assertSessionHasNoErrors();
        $boleta = $this->ultima();
        $this->assertSame('B001-000001', $boleta->numero_completo);
        $this->assertSame(2, $boleta->detalles()->count());
        $this->assertSame('FACTURADO', $pedido->refresh()->estado);
        $this->assertSame(0.0, (float) StockLote::query()->sum('cantidad_reservada'));
        $this->assertSame(0, PedidoVentaReserva::query()->count());
        $this->assertEquals(80.0, (float) StockLote::query()->sum('cantidad'));
        $this->assertSame(3, Kardex::query()->where('tipo_movimiento', 'VENTA')->count());

        $this->facturarPedido($pedido, [$linea->id => 1])->assertSessionHasErrors('pedido_id');

        $this->get(route('ventas.comprobantes.show', $factura))->assertInertia(fn ($p) => $p->component('ventas/comprobantes/Detalle')
            ->where('comprobante.id', $factura->id)
            ->where('trazabilidad.pedidos.0.id', $pedido->id)
            ->has('trazabilidad.comprobantes', 2));
        $this->assertSame('application/pdf', $this->get(route('ventas.comprobantes.pdf', $factura))->assertOk()->headers->get('Content-Type'));
    }

    public function test_anular_comprobante_devuelve_stock_y_reserva_al_mismo_costo(): void
    {
        $pedido = $this->crearPedido(5);
        $this->aprobar($pedido);
        $linea = $pedido->detalles()->firstOrFail();
        $this->facturarPedido($pedido, [$linea->id => 5])->assertSessionHasNoErrors();
        $factura = $this->ultima();
        $costos = $factura->detalles()->pluck('costo_unitario', 'lote_id');

        $this->post(route('ventas.comprobantes.anular', $factura), [])->assertSessionHasErrors('motivo');
        $this->post(route('ventas.comprobantes.anular', $factura), ['motivo' => 'Error de digitación'])->assertSessionHasNoErrors();
        $factura->refresh();
        $this->assertSame('ANULADA', $factura->estado);
        $this->assertStringContainsString('Error de digitación', (string) $factura->observacion);

        $this->assertEquals(30.0, (float) $this->stockLote($this->primero)->cantidad);
        $this->assertEquals(30.0, (float) $this->stockLote($this->primero)->cantidad_reservada);
        $this->assertEquals(100.0, (float) $this->stockLote($this->segundo)->cantidad);
        $this->assertEquals(20.0, (float) $this->stockLote($this->segundo)->cantidad_reservada);
        $this->assertSame('APROBADO', $pedido->refresh()->estado);
        $this->assertEquals(0.0, (float) $linea->refresh()->cantidad_atendida);
        $entradas = Kardex::query()->where('tipo_movimiento', 'ANULACION')->get();
        $this->assertCount(2, $entradas);
        foreach ($entradas as $e) {
            $this->assertEquals((float) $costos[$e->lote_id], (float) $e->costo_unitario);
        }

        $this->post(route('ventas.comprobantes.anular', $factura), ['motivo' => 'x'])->assertSessionHasErrors('estado');
        // Con el pedido reabierto se puede facturar de nuevo
        $this->facturarPedido($pedido, [$linea->id => 5])->assertSessionHasNoErrors();
        $this->assertSame('FACTURADO', $pedido->refresh()->estado);
    }

    public function test_venta_directa_respeta_reservas_tipo_de_cliente_y_costo(): void
    {
        $pedido = $this->crearPedido(10);
        $this->aprobar($pedido)->assertSessionHasNoErrors(); // reserva 30 de L-060 y 70 de L-200

        $this->venderDirecto(4)->assertSessionHasErrors('items.0.cantidad');
        $this->venderDirecto(1, ['tipo_comprobante' => 'FACTURA'])->assertSessionHasErrors('tipo_comprobante');
        $this->venderDirecto(1, [], 99)->assertSessionHasErrors('items.0.precio_unitario');
        $this->venderDirecto(1, ['items' => [[
            'producto_id' => $this->producto->id,
            'producto_presentacion_id' => $this->unidad->id,
            'cantidad' => 1,
            'precio_unitario' => 5,
        ]]])->assertSessionHasErrors('items.0.precio_unitario');
        $this->assertSame(0, Venta::query()->count());

        $this->venderDirecto(3)->assertSessionHasNoErrors();
        $boleta = $this->ultima();
        $this->assertSame('BOLETA', $boleta->tipo_comprobante);
        $this->assertNull($boleta->pedido_id);
        $this->assertSame($this->segundo->id, $boleta->detalles()->sole()->lote_id);
        $this->assertEquals(30.0, (float) $this->stockLote($this->primero)->cantidad_reservada);
        $this->assertEquals(70.0, (float) $this->stockLote($this->segundo)->cantidad);
        $this->assertEquals(70.0, (float) $this->stockLote($this->segundo)->cantidad_reservada);
        $this->venderDirecto(1)->assertSessionHasErrors('items.0.cantidad');

        $this->get(route('ventas.comprobantes.create', ['pedido' => $pedido->id]))->assertInertia(fn ($p) => $p->component('ventas/comprobantes/Formulario')
            ->where('pedido.id', $pedido->id));
        $this->get(route('ventas.comprobantes.index'))->assertInertia(fn ($p) => $p->component('ventas/comprobantes/Index')->has('registros.data', 1));
        $this->getJson(route('ventas.selector.pedidos', ['q' => 'PD01']))->assertOk()->assertJsonPath('data.0.id', $pedido->id);
    }

    public function test_nota_de_credito_por_devolucion_y_descuento(): void
    {
        $this->venderDirecto(3)->assertSessionHasNoErrors(); // 30 unidades de L-060
        $boleta = $this->ultima();
        $linea = $boleta->detalles()->sole();
        $this->assertSame($this->primero->id, $linea->lote_id);

        $nota = fn (array $datos) => $this->post(route('ventas.notas_credito.store'), ['venta_referencia_id' => $boleta->id, 'fecha_emision' => now()->toDateString(), ...$datos]);

        $nota(['motivo_nota' => '07', 'items' => [['venta_detalle_id' => $linea->id, 'cantidad' => 1]]])->assertSessionHasNoErrors();
        $nc = $this->ultima();
        $this->assertSame('NOTA_CREDITO', $nc->tipo_comprobante);
        $this->assertSame('FC01-000001', $nc->numero_completo);
        $this->assertEquals(118.00, (float) $nc->total);
        $this->assertEquals(10.0, (float) $this->stockLote($this->primero)->cantidad);
        $this->assertEquals((float) $linea->costo_unitario, (float) Kardex::query()->where('tipo_movimiento', 'DEVOLUCION_CLIENTE')->sole()->costo_unitario);
        $this->assertEquals(236.00, (float) $boleta->refresh()->saldo);

        $nota(['motivo_nota' => '07', 'items' => [['venta_detalle_id' => $linea->id, 'cantidad' => 3]]])->assertSessionHasErrors('items.0.cantidad');
        $nota(['motivo_nota' => '05', 'items' => [['venta_detalle_id' => $linea->id, 'monto' => 300]]])->assertSessionHasErrors('items.0.monto');

        $nota(['motivo_nota' => '05', 'items' => [['venta_detalle_id' => $linea->id, 'monto' => 36]]])->assertSessionHasNoErrors();
        $descuento = $this->ultima();
        $this->assertEquals(36.00, (float) $descuento->total);
        $this->assertEquals(0.0, (float) $descuento->detalles()->sole()->cantidad_unidades);
        $this->assertEquals(10.0, (float) $this->stockLote($this->primero)->cantidad);
        $this->assertEquals(200.00, (float) $boleta->refresh()->saldo);

        // No se anula el comprobante con notas vigentes; no se emite nota sobre una nota
        $this->post(route('ventas.comprobantes.anular', $boleta), ['motivo' => 'x'])->assertSessionHasErrors('estado');
        $this->post(route('ventas.notas_credito.store'), ['venta_referencia_id' => $nc->id, 'motivo_nota' => '01', 'fecha_emision' => now()->toDateString()])->assertSessionHasErrors('venta_referencia_id');

        // Devolución total: lo pendiente (2 cajas) supera lo no acreditado (236 − 36)
        $nota(['motivo_nota' => '06'])->assertSessionHasErrors('items');
        $this->post(route('ventas.notas_credito.anular', $descuento), ['motivo' => 'Descuento mal aplicado'])->assertSessionHasNoErrors();
        $this->assertEquals(236.00, (float) $boleta->refresh()->saldo);
        $nota(['motivo_nota' => '06'])->assertSessionHasNoErrors();
        $total = $this->ultima();
        $this->assertEquals(236.00, (float) $total->total);
        $this->assertEquals(0.00, (float) $boleta->refresh()->saldo);
        $this->assertSame('PAGADO', $boleta->estado_pago);
        $this->assertEquals(30.0, (float) $this->stockLote($this->primero)->cantidad);

        // Anular la nota retira lo devuelto y repone el saldo
        $this->post(route('ventas.notas_credito.anular', $total), ['motivo' => 'Cliente se quedó la mercadería'])->assertSessionHasNoErrors();
        $this->assertSame('ANULADA', $total->refresh()->estado);
        $this->assertEquals(10.0, (float) $this->stockLote($this->primero)->cantidad);
        $this->assertEquals(236.00, (float) $boleta->refresh()->saldo);

        $this->get(route('ventas.notas_credito.create', ['venta' => $boleta->id]))->assertInertia(fn ($p) => $p->component('ventas/notas-credito/Formulario')->where('venta.id', $boleta->id));
        $this->get(route('ventas.notas_credito.index'))->assertInertia(fn ($p) => $p->component('ventas/notas-credito/Index')->has('registros.data', 3));
        $this->get(route('ventas.notas_credito.show', $nc))->assertInertia(fn ($p) => $p->component('ventas/comprobantes/Detalle'));
    }
}
