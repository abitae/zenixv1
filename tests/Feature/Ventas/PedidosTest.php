<?php

namespace Tests\Feature\Ventas;

use App\Models\Configuracion\Configuracion;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\Productos\Producto;
use App\Models\Ventas\PedidoVentaReserva;
use App\Services\Inventario\ConsultaStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PedidosTest extends TestCase
{
    use PreparaVentas;
    use RefreshDatabase;

    private Lote $primero;

    private Lote $segundo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararVentas();
        // FEFO: vence antes el primero. Cuarentena y vencidos no son vendibles.
        $this->segundo = $this->stock('L-200', 200, 100, 6);
        $this->primero = $this->stock('L-060', 60, 30, 5);
        $this->stock('L-CUA', 30, 500, 5, 'CUARENTENA');
        $this->stock('L-VEN', 10, 500, 5)->update(['fecha_vencimiento' => now()->subDay()->toDateString()]);
    }

    private function disponible(): float
    {
        return (float) Producto::query()->whereKey($this->producto->id)
            ->select('productos.id')->tap(fn ($q) => app(ConsultaStock::class)->columnas($q, $this->almacen->id))->value('disponible');
    }

    public function test_aprobar_reserva_por_fefo_y_anular_libera_exactamente(): void
    {
        $pedido = $this->crearPedido(5);
        $this->assertSame('BORRADOR', $pedido->estado);
        $this->assertSame(0.0, (float) StockLote::query()->sum('cantidad_reservada'));
        $this->assertEquals(130.0, $this->disponible());

        $this->aprobar($pedido)->assertSessionHasNoErrors();
        $pedido->refresh();
        $this->assertSame('APROBADO', $pedido->estado);
        $this->assertSame($this->usuario->id, $pedido->aprobado_por);
        $this->assertEquals(30.0, (float) $this->stockLote($this->primero)->cantidad_reservada);
        $this->assertEquals(20.0, (float) $this->stockLote($this->segundo)->cantidad_reservada);
        $this->assertEquals(80.0, $this->disponible());
        $this->assertSame(2, PedidoVentaReserva::query()->count());
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('ventas.pedidos_por_facturar', 1)->where('pendientes.pedidos_por_facturar', 1)->where('ventas.pedidos_por_aprobar', 0));
        $this->get(route('ventas.pedidos.show', $pedido))->assertInertia(fn ($p) => $p->where('documento.detalles.0.reservado', 50)->has('documento.detalles.0.reservas', 2));

        $this->get(route('ventas.pedidos.edit', $pedido))->assertRedirect(route('ventas.pedidos.show', $pedido));
        $this->put(route('ventas.pedidos.update', $pedido), $this->documento([], 1))->assertSessionHasErrors('estado');
        $this->aprobar($pedido)->assertSessionHasErrors('estado');

        $this->post(route('ventas.pedidos.anular', $pedido), ['motivo' => 'Sin stock en ruta'])->assertSessionHasNoErrors();
        $this->assertSame('ANULADO', $pedido->refresh()->estado);
        $this->assertSame(0.0, (float) StockLote::query()->sum('cantidad_reservada'));
        $this->assertSame(0, PedidoVentaReserva::query()->count());
        $this->post(route('ventas.pedidos.anular', $pedido), ['motivo' => 'otra vez'])->assertSessionHasErrors('estado');
    }

    public function test_stock_insuficiente_y_reservas_de_otros_pedidos(): void
    {
        $grande = $this->crearPedido(14);
        $this->aprobar($grande)->assertSessionHasErrors('items.0.cantidad');
        $this->assertSame('BORRADOR', $grande->refresh()->estado);
        $this->assertSame(0.0, (float) StockLote::query()->sum('cantidad_reservada'));

        $a = $this->crearPedido(10);
        $this->aprobar($a)->assertSessionHasNoErrors();
        $b = $this->crearPedido(4); // quedan 30 libres
        $this->aprobar($b)->assertSessionHasErrors('items.0.cantidad');
        $c = $this->crearPedido(3);
        $this->aprobar($c)->assertSessionHasNoErrors();
        $this->assertEquals(130.0, (float) StockLote::query()->whereIn('lote_id', [$this->primero->id, $this->segundo->id])->sum('cantidad_reservada'));
        $this->assertEquals(0.0, $this->disponible());

        // Un lote bloqueado deja de ser vendible para nuevas reservas, pero la reserva existente se conserva
        $this->post(route('ventas.pedidos.anular', $c), ['motivo' => 'x'])->assertSessionHasNoErrors();
        $this->segundo->update(['estado' => 'BLOQUEADO']);
        $this->aprobar($b)->assertSessionHasErrors('items.0.cantidad');
    }

    public function test_credito_del_cliente_y_vencimiento(): void
    {
        $this->empresa->update(['limite_credito' => 300]);
        $pedido = $this->crearPedido(3, ['condicion_pago' => 'CREDITO', 'dias_credito' => 30]); // 354
        $this->aprobar($pedido)->assertSessionHasErrors('estado');
        $this->put(route('ventas.pedidos.update', $pedido), $this->documento(['condicion_pago' => 'CREDITO'], 2))->assertSessionHasNoErrors();
        $this->empresa->update(['bloqueado' => true]);
        $this->aprobar($pedido)->assertSessionHasErrors('estado');
        Configuracion::create(['grupo' => 'ventas', 'clave' => 'ventas.permitir_credito_bloqueado', 'valor' => '1', 'tipo' => 'bool']);
        $this->aprobar($pedido)->assertSessionHasNoErrors();
        $this->assertSame('APROBADO', $pedido->refresh()->estado);

        $pedido->update(['valido_hasta' => now()->subDay()->toDateString()]);
        $this->artisan('ventas:vencer-documentos')->assertExitCode(0);
        $this->assertSame('VENCIDO', $pedido->refresh()->estado);
        $this->assertSame(0.0, (float) StockLote::query()->sum('cantidad_reservada'));
        $this->assertSame(0, PedidoVentaReserva::query()->count());
    }
}
