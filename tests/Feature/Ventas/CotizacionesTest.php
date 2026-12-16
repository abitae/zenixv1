<?php

namespace Tests\Feature\Ventas;

use App\Models\Inventario\StockLote;
use App\Models\Ventas\PedidoVenta;
use App\Services\Ventas\GuardaDocumentoVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CotizacionesTest extends TestCase
{
    use PreparaVentas;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararVentas();
        $this->stock('L-A', 90, 100, 6);
    }

    private function cotizar(array $extra = [], float $cajas = 2, float $precio = 118, float $descuento = 0): PedidoVenta
    {
        $this->post(route('ventas.cotizaciones.store'), $this->documento($extra, $cajas, $precio, $descuento))->assertSessionHasNoErrors();

        return PedidoVenta::query()->cotizaciones()->latest('id')->firstOrFail();
    }

    public function test_ciclo_de_estados_conversion_unica_y_sin_reserva(): void
    {
        $c = $this->cotizar();
        $this->assertSame('CV01-000001', $c->numero);
        $this->assertSame('BORRADOR', $c->estado);
        $this->assertEquals(236.00, (float) $c->total);
        $this->assertEquals(200.00, (float) $c->subtotal);
        $this->assertEquals(36.00, (float) $c->igv);
        $this->assertSame($this->soles->id, $c->moneda_id);
        $this->assertSame(now()->addDays(7)->toDateString(), $c->valido_hasta->toDateString());

        $this->get(route('ventas.cotizaciones.index'))->assertInertia(fn ($p) => $p->component('ventas/cotizaciones/Index')->has('registros.data', 1));
        $this->get(route('ventas.cotizaciones.show', $c))->assertInertia(fn ($p) => $p->component('ventas/cotizaciones/Detalle')
            ->where('documento.detalles.0.disponible', 100)
            ->where('documento.trazabilidad.cotizacion.id', $c->id));

        $this->post(route('ventas.cotizaciones.enviar', $c))->assertSessionHasNoErrors();
        $this->assertSame('ENVIADA', $c->refresh()->estado);
        $this->assertNotNull($c->enviado_at);

        // Editar una enviada la devuelve a borrador
        $this->put(route('ventas.cotizaciones.update', $c), $this->documento([], 3))->assertSessionHasNoErrors();
        $this->assertSame('BORRADOR', $c->refresh()->estado);
        $this->assertEquals(354.00, (float) $c->total);
        $this->assertSame(1, $c->detalles()->count());

        $this->post(route('ventas.cotizaciones.enviar', $c));
        $this->post(route('ventas.cotizaciones.aceptar', $c))->assertSessionHasNoErrors();
        $this->assertSame('ACEPTADA', $c->refresh()->estado);
        $this->assertSame(0.0, (float) StockLote::query()->sum('cantidad_reservada'));

        $this->post(route('ventas.cotizaciones.convertir', $c))->assertSessionHasNoErrors()->assertRedirect();
        $pedido = PedidoVenta::query()->pedidos()->firstOrFail();
        $this->assertSame('CONVERTIDA', $c->refresh()->estado);
        $this->assertSame($c->id, $pedido->origen_id);
        $this->assertSame('BORRADOR', $pedido->estado);
        $this->assertSame('PD01-000001', $pedido->numero);
        $this->assertSame($c->detalles()->value('id'), $pedido->detalles()->value('origen_detalle_id'));
        $this->assertEquals(354.00, (float) $pedido->total);

        $this->post(route('ventas.cotizaciones.convertir', $c))->assertSessionHasErrors('estado');
        $this->assertSame(1, PedidoVenta::query()->pedidos()->count());

        // Anular el pedido devuelve la cotización a aceptada para convertirla otra vez
        $this->post(route('ventas.pedidos.anular', $pedido), ['motivo' => 'Cliente cambió cantidades'])->assertSessionHasNoErrors();
        $this->assertSame('ACEPTADA', $c->refresh()->estado);
        $this->post(route('ventas.cotizaciones.convertir', $c))->assertSessionHasNoErrors();
        $this->assertSame(2, PedidoVenta::query()->pedidos()->count());
        $this->post(route('ventas.cotizaciones.anular', $c), ['motivo' => 'x'])->assertSessionHasErrors('estado');
    }

    public function test_transiciones_invalidas_rechazo_vencimiento_y_duplicado(): void
    {
        $c = $this->cotizar();
        $this->post(route('ventas.cotizaciones.aceptar', $c))->assertSessionHasErrors('estado');
        $this->post(route('ventas.cotizaciones.convertir', $c))->assertSessionHasErrors('estado');

        $this->post(route('ventas.cotizaciones.enviar', $c));
        $this->post(route('ventas.cotizaciones.rechazar', $c), [])->assertSessionHasErrors('motivo');
        $this->post(route('ventas.cotizaciones.rechazar', $c), ['motivo' => 'Precio alto'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('RECHAZADA', $c->estado);
        $this->assertSame('Precio alto', $c->motivo_rechazo);
        $this->get(route('ventas.cotizaciones.edit', $c))->assertRedirect(route('ventas.cotizaciones.show', $c));

        // Vencimiento perezoso al consultar y por comando
        $vencida = $this->cotizar();
        $this->post(route('ventas.cotizaciones.enviar', $vencida));
        $vencida->update(['valido_hasta' => now()->subDay()->toDateString()]);
        $this->get(route('ventas.cotizaciones.index'))->assertOk();
        $this->assertSame('VENCIDA', $vencida->refresh()->estado);
        $this->post(route('ventas.cotizaciones.aceptar', $vencida))->assertSessionHasErrors('estado');

        $otra = $this->cotizar();
        $this->post(route('ventas.cotizaciones.enviar', $otra));
        $otra->update(['valido_hasta' => now()->subDay()->toDateString()]);
        $this->artisan('ventas:vencer-documentos')->assertExitCode(0);
        $this->assertSame('VENCIDA', $otra->refresh()->estado);

        $this->post(route('ventas.cotizaciones.duplicar', $vencida))->assertSessionHasNoErrors();
        $copia = PedidoVenta::query()->cotizaciones()->latest('id')->first();
        $this->assertNotSame($vencida->id, $copia->id);
        $this->assertSame('BORRADOR', $copia->estado);
        $this->assertEquals((float) $vencida->total, (float) $copia->total);

        $this->post(route('ventas.cotizaciones.anular', $vencida), ['motivo' => 'Sin respuesta'])->assertSessionHasNoErrors();
        $this->assertSame('ANULADA', $vencida->refresh()->estado);
        $this->post(route('ventas.cotizaciones.enviar', $vencida))->assertSessionHasErrors('estado');
    }

    public function test_precio_minimo_descuento_y_version_desactualizada(): void
    {
        $this->post(route('ventas.cotizaciones.store'), $this->documento([], 2, 99))->assertSessionHasErrors('items.0.precio_unitario');
        // 2 × 118 − 40 = 196 → 98 por caja: bajo el mínimo de 100
        $this->post(route('ventas.cotizaciones.store'), $this->documento([], 2, 118, 40))->assertSessionHasErrors('items.0.precio_unitario');
        $this->post(route('ventas.cotizaciones.store'), $this->documento([], 2, 118, 300))->assertSessionHasErrors('items.0.descuento');
        $this->assertSame(0, PedidoVenta::query()->count());

        $c = $this->cotizar([], 2, 118, 30); // 103 por caja
        $this->assertEquals(206.00, (float) $c->total);
        $this->assertEquals(30.00, (float) $c->descuento);

        $version = GuardaDocumentoVenta::version($c);
        $this->put(route('ventas.cotizaciones.update', $c), $this->documento(['version' => $version], 4))->assertSessionHasNoErrors();
        $this->put(route('ventas.cotizaciones.update', $c), $this->documento(['version' => $version], 5))->assertSessionHasErrors('version');
        $this->assertEquals(472.00, (float) $c->refresh()->total);

        // Presentación de otro producto o repetida
        $datos = $this->documento();
        $datos['items'][] = $datos['items'][0];
        $this->post(route('ventas.cotizaciones.store'), $datos)->assertSessionHasErrors('items.1.producto_presentacion_id');
    }

    public function test_formularios_y_pdf(): void
    {
        $c = $this->cotizar();
        $this->get(route('ventas.cotizaciones.create'))->assertInertia(fn ($p) => $p->component('ventas/cotizaciones/Formulario')->where('documento', null)->has('almacenes', 1)->where('igv', 18));
        $this->get(route('ventas.cotizaciones.edit', $c))->assertInertia(fn ($p) => $p->component('ventas/cotizaciones/Formulario')
            ->where('documento.items.0.producto.presentaciones.1.precio', 118)
            ->where('documento.items.0.producto.presentaciones.1.precio_minimo', 100)
            ->where('documento.cliente.razon_social', 'Botica Central SAC'));
        $this->getJson(route('ventas.selector.productos', ['q' => 'parace', 'lista_precio_id' => $this->lista->id, 'almacen_id' => $this->almacen->id]))
            ->assertOk()->assertJsonPath('0.stock_almacen', 100)->assertJsonPath('0.presentaciones.1.precio', 118);
        $this->getJson(route('ventas.selector.clientes', ['q' => '2050']))->assertOk()->assertJsonPath('data.0.id', $this->empresa->id)->assertJsonPath('mas', false);

        $respuesta = $this->get(route('ventas.cotizaciones.pdf', $c));
        $respuesta->assertOk();
        $this->assertSame('application/pdf', $respuesta->headers->get('Content-Type'));
        $this->get(route('ventas.cotizaciones.index', ['exportar' => 'csv']))->assertOk()->assertDownload();
        // Un pedido no se abre como cotización
        $this->post(route('ventas.cotizaciones.enviar', $c));
        $this->post(route('ventas.cotizaciones.aceptar', $c));
        $this->post(route('ventas.cotizaciones.convertir', $c));
        $this->get(route('ventas.cotizaciones.show', PedidoVenta::query()->pedidos()->first()))->assertNotFound();
    }
}
