<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cobros de ventas y pagos de compras, con saldos y estado de pago coherentes.
 *  - Ventas al contado: cobro el mismo día.
 *  - Ventas a crédito: los clientes puntuales pagan casi todo (a veces con atraso); ~12 % de los clientes
 *    son morosos y dejan la mitad de sus facturas impagas o con pago parcial.
 *  - Las notas de crédito reducen el saldo de la venta que modifican.
 *  - Clientes con deuda vencida hace más de 60 días quedan bloqueados.
 */
class TesoreriaSeeder extends Seeder
{
    use SeederHelpers;

    public function run(): void
    {
        $hoy = Carbon::today();
        $metodos = DB::table('metodos_pago')->get(['id', 'nombre', 'requiere_referencia'])->keyBy('nombre')->all();
        $vendedorUsuario = DB::table('vendedores')->pluck('user_id', 'id')->all();
        $cajeros = [];
        foreach (DB::table('users')->where('email', 'like', 'caja%')->get(['id', 'almacen_defecto_id']) as $u) {
            $cajeros[$u->almacen_defecto_id] = $u->id;
        }

        $pen = DB::table('monedas')->where('codigo', 'PEN')->value('id');

        DB::transaction(function () use ($hoy, $metodos, $vendedorUsuario, $cajeros, $pen) {
            // ---------- Cobros ----------
            $notas = DB::table('ventas')->where('tipo_comprobante', 'NOTA_CREDITO')->where('estado', 'EMITIDA')
                ->groupBy('venta_referencia_id')->selectRaw('venta_referencia_id, SUM(total) as total')->pluck('total', 'venta_referencia_id')->all();

            $ventas = DB::table('ventas')->whereIn('tipo_comprobante', ['FACTURA', 'BOLETA'])->where('estado', 'EMITIDA')
                ->orderBy('fecha_emision')->get(['id', 'cliente_id', 'vendedor_id', 'almacen_id', 'fecha_emision', 'fecha_vencimiento', 'condicion_pago', 'total']);

            $aplicaciones = [];
            $actualizaciones = [];
            $morosos = [];
            foreach ($ventas as $v) {
                $neto = round($v->total - ($notas[$v->id] ?? 0), 2);
                $emision = Carbon::parse($v->fecha_emision);
                $pagos = []; // [fecha, monto]

                if ($neto > 0) {
                    if ($v->condicion_pago === 'CONTADO') {
                        $pagos[] = [$emision->copy(), $neto];
                    } else {
                        $dias = max(1, $emision->diffInDays(Carbon::parse($v->fecha_vencimiento)));
                        // ~12 % de los clientes a crédito son morosos: la mitad de sus facturas quedan impagas o con pago parcial
                        $moroso = $morosos[$v->cliente_id] ??= $this->chance(0.12);
                        $r = $moroso ? mt_rand(1, 100) : mt_rand(1, 97);
                        if ($r <= ($moroso ? 50 : 96)) {
                            $pagos[] = [$emision->copy()->addDays(mt_rand((int) ($dias * 0.5), (int) $dias + 15))->setTime(mt_rand(9, 18), mt_rand(0, 59)), $neto];
                        } elseif ($r <= 88) {
                            $pagos[] = [$emision->copy()->addDays(mt_rand(1, (int) $dias))->setTime(mt_rand(9, 18), mt_rand(0, 59)), round($neto * $this->aleatorio(0.3, 0.7), 2)];
                        }
                    }
                }

                $pagado = 0;
                foreach ($pagos as [$fecha, $monto]) {
                    if ($fecha->gt($hoy->copy()->endOfDay())) {
                        continue; // aún no llega la fecha de pago
                    }
                    $metodo = $v->condicion_pago === 'CONTADO'
                        ? $this->elegir(['EFECTIVO', 'EFECTIVO', 'EFECTIVO', 'YAPE', 'YAPE', 'PLIN', 'TARJETA', 'TARJETA', 'TRANSFERENCIA'])
                        : $this->elegir(['TRANSFERENCIA', 'TRANSFERENCIA', 'DEPOSITO', 'YAPE', 'CHEQUE', 'EFECTIVO']);
                    $serie = $this->serie('COBRO', $v->almacen_id);
                    [, $ref] = $this->numerar($serie);
                    $ts = $this->ts($fecha->toDateTimeString());

                    $cobroId = DB::table('cobros')->insertGetId([
                        'serie_id' => $serie->id,
                        'numero' => $ref,
                        'fecha' => $fecha->toDateString(),
                        'cliente_id' => $v->cliente_id,
                        'vendedor_id' => $v->condicion_pago === 'CREDITO' ? $v->vendedor_id : null,
                        'metodo_pago_id' => $metodos[$metodo]->id,
                        'referencia' => $metodos[$metodo]->requiere_referencia ? $this->faker()->numerify('########') : null,
                        'moneda_id' => $pen,
                        'tipo_cambio' => 1,
                        'monto' => $monto,
                        'estado' => 'REGISTRADO',
                        'user_id' => $v->condicion_pago === 'CREDITO' && $v->vendedor_id ? $vendedorUsuario[$v->vendedor_id] : ($cajeros[$v->almacen_id] ?? null),
                    ] + $ts);
                    $aplicaciones[] = ['cobro_id' => $cobroId, 'venta_id' => $v->id, 'monto' => $monto] + $ts;
                    $pagado += $monto;
                }

                $saldo = max(0, round($neto - $pagado, 2));
                $actualizaciones[$v->id] = [$saldo, $saldo <= 0 ? 'PAGADO' : ($pagado > 0 ? 'PARCIAL' : 'PENDIENTE')];
            }
            $this->insertarMasivo('cobro_aplicaciones', $aplicaciones);
            $this->actualizarSaldos('ventas', $actualizaciones);

            // Clientes con deuda vencida hace más de 60 días → bloqueados
            $morosos = DB::table('ventas')->where('saldo', '>', 0)->where('fecha_vencimiento', '<', $hoy->copy()->subDays(60)->toDateString())
                ->distinct()->pluck('cliente_id');
            DB::table('clientes')->whereIn('id', $morosos)->update(['bloqueado' => true]);

            // ---------- Pagos a proveedores ----------
            $usuarioCompras = DB::table('users')->where('email', 'compras@zenix.test')->value('id');
            $compras = DB::table('compras')->where('estado', 'REGISTRADA')->orderBy('fecha_emision')
                ->get(['id', 'proveedor_id', 'fecha_emision', 'fecha_vencimiento_pago', 'moneda_id', 'tipo_cambio', 'total']);

            $aplicaciones = [];
            $actualizaciones = [];
            foreach ($compras as $c) {
                $emision = Carbon::parse($c->fecha_emision);
                $vence = Carbon::parse($c->fecha_vencimiento_pago);
                $monto = 0;
                $fecha = null;
                $r = mt_rand(1, 100);

                if ($vence->lte($hoy)) {
                    if ($r <= 92) {
                        $monto = (float) $c->total;
                    } elseif ($r <= 97) {
                        $monto = round($c->total * 0.5, 2);
                    }
                    $fecha = $vence->copy()->subDays(mt_rand(0, 5));
                } elseif ($r <= 10) {
                    $monto = (float) $c->total;
                    $fecha = $hoy->copy()->subDays(mt_rand(0, 3));
                }
                if ($fecha && $fecha->lt($emision)) {
                    $fecha = $emision->copy();
                }

                if ($monto > 0) {
                    $metodo = $this->elegir(['TRANSFERENCIA', 'TRANSFERENCIA', 'TRANSFERENCIA', 'DEPOSITO', 'CHEQUE']);
                    $serie = $this->serie('PAGO');
                    [, $ref] = $this->numerar($serie);
                    $ts = $this->ts($fecha->copy()->setTime(11, 0)->toDateTimeString());
                    $pagoId = DB::table('pagos')->insertGetId([
                        'serie_id' => $serie->id,
                        'numero' => $ref,
                        'fecha' => $fecha->toDateString(),
                        'proveedor_id' => $c->proveedor_id,
                        'metodo_pago_id' => $metodos[$metodo]->id,
                        'referencia' => $this->faker()->numerify('########'),
                        'moneda_id' => $c->moneda_id,
                        'tipo_cambio' => $c->tipo_cambio,
                        'monto' => $monto,
                        'estado' => 'REGISTRADO',
                        'user_id' => $usuarioCompras,
                    ] + $ts);
                    $aplicaciones[] = ['pago_id' => $pagoId, 'compra_id' => $c->id, 'monto' => $monto] + $ts;
                }

                $saldo = max(0, round($c->total - $monto, 2));
                $actualizaciones[$c->id] = [$saldo, $saldo <= 0 ? 'PAGADO' : ($monto > 0 ? 'PARCIAL' : 'PENDIENTE')];
            }
            $this->insertarMasivo('pago_aplicaciones', $aplicaciones);
            $this->actualizarSaldos('compras', $actualizaciones);

            $this->guardarCorrelativos();
        });
    }

    /** @param array<int, array{0: float, 1: string}> $actualizaciones id => [saldo, estado_pago] */
    private function actualizarSaldos(string $tabla, array $actualizaciones): void
    {
        $grupos = [];
        foreach ($actualizaciones as $id => [$saldo, $estado]) {
            $grupos[$estado.'|'.$saldo][] = $id;
        }
        foreach ($grupos as $clave => $ids) {
            [$estado, $saldo] = explode('|', $clave);
            foreach (array_chunk($ids, 500) as $lote) {
                DB::table($tabla)->whereIn('id', $lote)->update(['saldo' => (float) $saldo, 'estado_pago' => $estado]);
            }
        }
    }
}
