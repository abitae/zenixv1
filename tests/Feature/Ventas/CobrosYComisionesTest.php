<?php

namespace Tests\Feature\Ventas;

use App\Models\Comisiones\Comision;
use App\Models\Comisiones\LiquidacionComision;
use App\Models\Comisiones\ReglaComision;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\Cobro;
use App\Models\Ventas\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CobrosYComisionesTest extends TestCase
{
    use PreparaVentas;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararVentas();
        $this->stock('L-200', 200, 100, 6);
        $this->stock('L-060', 60, 30, 5);
    }

    private function facturar(float $cajas, ?Vendedor $vendedor = null): Venta
    {
        $this->venderDirecto($cajas, ['tipo_comprobante' => 'FACTURA', 'cliente_id' => $this->empresa->id, 'vendedor_id' => ($vendedor ?? $this->vendedor)->id])->assertSessionHasNoErrors();

        return Venta::query()->latest('id')->firstOrFail();
    }

    private function cobro(array $extra): array
    {
        return ['fecha' => now()->toDateString(), 'metodo_pago_id' => $this->efectivo->id, ...$extra];
    }

    public function test_cobro_multiple_parcial_y_anulacion(): void
    {
        $a = $this->facturar(2); // 236
        $b = $this->facturar(1); // 118
        $this->venderDirecto(1)->assertSessionHasNoErrors();
        $boleta = Venta::query()->latest('id')->first();

        $this->post(route('ventas.cuentas_cobrar.cobrar_varios'), $this->cobro(['aplicaciones' => [
            ['venta_id' => $a->id, 'monto' => 10], ['venta_id' => $boleta->id, 'monto' => 10],
        ]]))->assertSessionHasErrors('aplicaciones');
        $this->post(route('ventas.cuentas_cobrar.cobrar', $b), $this->cobro(['monto' => 200]))->assertSessionHasErrors('monto');

        $this->post(route('ventas.cuentas_cobrar.cobrar_varios'), $this->cobro(['aplicaciones' => [
            ['venta_id' => $a->id, 'monto' => 236], ['venta_id' => $b->id, 'monto' => 50],
        ]]))->assertSessionHasNoErrors();
        $cobro = Cobro::query()->sole();
        $this->assertSame('CB01-000001', $cobro->numero);
        $this->assertEquals(286.00, (float) $cobro->monto);
        $this->assertSame(2, $cobro->aplicaciones()->count());
        $this->assertEquals(0.00, (float) $a->refresh()->saldo);
        $this->assertSame('PAGADO', $a->estado_pago);
        $this->assertEquals(68.00, (float) $b->refresh()->saldo);
        $this->assertSame('PARCIAL', $b->estado_pago);
        $this->post(route('ventas.cuentas_cobrar.cobrar', $a), $this->cobro(['monto' => 1]))->assertSessionHasErrors('monto');

        // Con cobros no se anula el comprobante
        $this->post(route('ventas.comprobantes.anular', $a), ['motivo' => 'x'])->assertSessionHasErrors('estado');

        $this->get(route('ventas.cuentas_cobrar.index'))->assertInertia(fn ($p) => $p->component('ventas/cuentas-cobrar/Index')
            ->where('conteo.pendientes', 2)->where('conteo.cobradas', 1));
        $this->assertSame('application/pdf', $this->get(route('ventas.cobros.pdf', $cobro))->assertOk()->headers->get('Content-Type'));

        $this->post(route('ventas.cobros.anular', $cobro))->assertSessionHasNoErrors();
        $this->assertSame('ANULADO', $cobro->refresh()->estado);
        $this->assertEquals(236.00, (float) $a->refresh()->saldo);
        $this->assertSame('PENDIENTE', $a->estado_pago);
        $this->assertEquals(118.00, (float) $b->refresh()->saldo);
        $this->post(route('ventas.cobros.anular', $cobro))->assertSessionHasErrors('cobro');
        $this->post(route('ventas.comprobantes.anular', $a), ['motivo' => 'Cobro revertido'])->assertSessionHasNoErrors();
    }

    public function test_cobro_respeta_el_saldo_tras_nota_de_credito(): void
    {
        $a = $this->facturar(2);
        $linea = $a->detalles()->first();
        $this->post(route('ventas.notas_credito.store'), ['venta_referencia_id' => $a->id, 'motivo_nota' => '07', 'fecha_emision' => now()->toDateString(), 'items' => [['venta_detalle_id' => $linea->id, 'cantidad' => 1]]])->assertSessionHasNoErrors();
        $nota = Venta::query()->latest('id')->first();
        $this->assertEquals(118.00, (float) $a->refresh()->saldo);
        $this->post(route('ventas.cuentas_cobrar.cobrar', $a), $this->cobro(['monto' => 236]))->assertSessionHasErrors('monto');
        $this->post(route('ventas.cuentas_cobrar.cobrar', $nota), $this->cobro(['monto' => 1]))->assertSessionHasErrors('monto');
        $this->post(route('ventas.cuentas_cobrar.cobrar', $a), $this->cobro(['monto' => 118]))->assertSessionHasNoErrors();
        $this->assertSame('PAGADO', $a->refresh()->estado_pago);

        // Anular el cobro no puede reponer más de lo que la nota dejó por cobrar
        $this->post(route('ventas.cobros.anular', Cobro::query()->sole()))->assertSessionHasNoErrors();
        $this->assertEquals(118.00, (float) $a->refresh()->saldo);
    }

    public function test_comisiones_por_regla_y_base_con_liquidacion(): void
    {
        // La regla por producto prevalece sobre la del vendedor aunque esta tenga más prioridad
        $this->post(route('ventas.reglas_comision.store'), ['vendedor_id' => $this->vendedor->id, 'porcentaje' => 3, 'prioridad' => 99, 'activo' => true])->assertSessionHasNoErrors();
        $this->post(route('ventas.reglas_comision.store'), ['vendedor_id' => $this->vendedor->id, 'producto_id' => $this->producto->id, 'porcentaje' => 8, 'activo' => true])->assertSessionHasNoErrors();
        $reglaProducto = ReglaComision::query()->whereNotNull('producto_id')->sole();

        $a = $this->facturar(2);
        $comision = Comision::query()->where('venta_id', $a->id)->sole();
        $this->assertEquals(200.00, (float) $comision->base_calculo);
        $this->assertEquals(8.0, (float) $comision->porcentaje);
        $this->assertEquals(16.00, (float) $comision->monto);
        $this->assertSame($reglaProducto->id, $comision->regla_comision_id);

        // UTILIDAD: valor de venta menos costo congelado, sin reglas → porcentaje del vendedor
        $utilidad = Vendedor::create(['codigo' => 'V02', 'nombres' => 'Beto Utilidad', 'comision_porcentaje' => 10, 'base_comision' => 'UTILIDAD', 'activo' => true]);
        $u = $this->facturar(1, $utilidad);
        $detalle = $u->detalles()->sole();
        $base = round(100 - (float) $detalle->costo_unitario * 10, 2);
        $cu = Comision::query()->where('venta_id', $u->id)->sole();
        $this->assertEquals($base, (float) $cu->base_calculo);
        $this->assertEquals(round($base * 0.10, 2), (float) $cu->monto);

        // COBRADO: nada al emitir; proporcional al cobro; se anula con el cobro
        $cobrado = Vendedor::create(['codigo' => 'V03', 'nombres' => 'Caro Cobrado', 'comision_porcentaje' => 5, 'base_comision' => 'COBRADO', 'activo' => true]);
        $c = $this->facturar(1, $cobrado);
        $this->assertSame(0, Comision::query()->where('venta_id', $c->id)->count());
        $this->post(route('ventas.cuentas_cobrar.cobrar', $c), $this->cobro(['monto' => 59]))->assertSessionHasNoErrors();
        $cc = Comision::query()->where('venta_id', $c->id)->sole();
        $this->assertEquals(50.00, (float) $cc->base_calculo);
        $this->assertEquals(2.50, (float) $cc->monto);
        $this->assertNotNull($cc->cobro_aplicacion_id);
        $this->post(route('ventas.cobros.anular', Cobro::query()->sole()));
        $this->assertSame('ANULADA', $cc->refresh()->estado);

        // Nota de crédito: comisión negativa con la misma regla
        $this->post(route('ventas.notas_credito.store'), ['venta_referencia_id' => $a->id, 'motivo_nota' => '07', 'fecha_emision' => now()->toDateString(), 'items' => [['venta_detalle_id' => $a->detalles()->first()->id, 'cantidad' => 1]]])->assertSessionHasNoErrors();
        $nota = Venta::query()->latest('id')->first();
        $this->assertEquals(-8.00, (float) Comision::query()->where('venta_id', $nota->id)->sole()->monto);

        // Liquidación: BORRADOR → ajustes → APROBADA → PAGADA
        $hoy = now()->toDateString();
        $this->post(route('ventas.comisiones.liquidar'), ['vendedor_id' => $this->vendedor->id, 'desde' => $hoy, 'hasta' => $hoy])->assertSessionHasNoErrors();
        $liquidacion = LiquidacionComision::query()->sole();
        $this->assertSame('LQ01-000001', $liquidacion->numero);
        $this->assertEquals(8.00, (float) $liquidacion->total_comision);
        $this->assertEquals(100.00, (float) $liquidacion->total_ventas);
        $this->get(route('ventas.liquidaciones.show', $liquidacion))->assertInertia(fn ($p) => $p->component('ventas/comisiones/Liquidacion'));
        $this->get(route('ventas.comisiones.index'))->assertInertia(fn ($p) => $p->component('ventas/comisiones/Index')->has('liquidaciones', 1));

        $this->put(route('ventas.liquidaciones.ajustar', $liquidacion), ['ajustes' => 2])->assertSessionHasNoErrors();
        $this->assertEquals(10.00, (float) $liquidacion->refresh()->total_pagar);
        $this->post(route('ventas.liquidaciones.pagar', $liquidacion), ['fecha_pago' => $hoy])->assertSessionHasErrors('estado');
        $this->post(route('ventas.liquidaciones.aprobar', $liquidacion))->assertSessionHasNoErrors();
        $this->assertSame(2, Comision::query()->where('liquidacion_id', $liquidacion->id)->where('estado', 'LIQUIDADA')->count());
        $this->put(route('ventas.liquidaciones.ajustar', $liquidacion), ['ajustes' => 5])->assertSessionHasErrors('estado');
        $this->post(route('ventas.liquidaciones.pagar', $liquidacion), ['fecha_pago' => $hoy])->assertSessionHasNoErrors();
        $this->assertSame('PAGADA', $liquidacion->refresh()->estado);

        // Anular la nota ya liquidada genera un ajuste opuesto pendiente, que se liquida y se puede descartar
        $this->post(route('ventas.notas_credito.anular', $nota), ['motivo' => 'Error'])->assertSessionHasNoErrors();
        $ajuste = Comision::query()->where('venta_id', $nota->id)->where('estado', 'PENDIENTE')->sole();
        $this->assertEquals(8.00, (float) $ajuste->monto);
        $this->post(route('ventas.comisiones.liquidar'), ['vendedor_id' => $this->vendedor->id, 'desde' => $hoy, 'hasta' => $hoy])->assertSessionHasNoErrors();
        $segunda = LiquidacionComision::query()->latest('id')->first();
        $this->assertEquals(8.00, (float) $segunda->total_comision);
        $this->delete(route('ventas.liquidaciones.descartar', $segunda))->assertSessionHasNoErrors();
        $this->assertNull($ajuste->refresh()->liquidacion_id);
        $this->assertSame(1, LiquidacionComision::query()->count());

        $this->post(route('ventas.comisiones.liquidar'), ['vendedor_id' => $cobrado->id, 'desde' => $hoy, 'hasta' => $hoy])->assertSessionHasErrors('vendedor_id');
    }
}
