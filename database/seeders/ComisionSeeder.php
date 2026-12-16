<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de comisión, comisiones por venta según la base de cada vendedor y liquidaciones mensuales.
 *  - VENTA_NETA: por línea de venta, sobre el subtotal sin IGV, aplicando la regla más específica.
 *  - UTILIDAD:   por línea de venta, sobre (subtotal − costo).
 *  - COBRADO:    por cada cobro aplicado, sobre el monto cobrado sin IGV.
 *  Las notas de crédito generan comisiones negativas. Meses cerrados: liquidación PAGADA
 *  (el mes anterior queda APROBADA); el mes en curso queda PENDIENTE.
 */
class ComisionSeeder extends Seeder
{
    use SeederHelpers;

    public function run(): void
    {
        $hoy = Carbon::today();
        $inicio = $hoy->copy()->subMonths($this->meses())->startOfMonth()->toDateString();
        $ts = $this->ts();

        // ---------- Reglas ----------
        $categoria = fn (string $nombre) => DB::table('categorias')->where('nombre', $nombre)->value('id');
        $vendedores = DB::table('vendedores')->get(['id', 'user_id', 'comision_porcentaje', 'base_comision', 'meta_mensual'])->keyBy('id')->all();
        $primerVendedor = array_key_first($vendedores);

        $reglas = [
            ['vendedor_id' => null, 'categoria_id' => $categoria('Vitaminas y suplementos'), 'laboratorio_id' => null, 'producto_id' => null, 'porcentaje' => 4.00, 'prioridad' => 0],
            ['vendedor_id' => null, 'categoria_id' => null, 'laboratorio_id' => DB::table('laboratorios')->inRandomOrder()->value('id'), 'producto_id' => null, 'porcentaje' => 3.50, 'prioridad' => 0],
            ['vendedor_id' => $primerVendedor, 'categoria_id' => $categoria('Antibióticos y antiinfecciosos'), 'laboratorio_id' => null, 'producto_id' => null, 'porcentaje' => 3.00, 'prioridad' => 1],
        ];
        foreach (DB::table('productos')->inRandomOrder()->limit(3)->pluck('id') as $productoId) {
            $reglas[] = ['vendedor_id' => null, 'categoria_id' => null, 'laboratorio_id' => null, 'producto_id' => $productoId, 'porcentaje' => 5.00, 'prioridad' => 0];
        }
        foreach ($reglas as &$r) {
            $r += ['vigente_desde' => $inicio, 'vigente_hasta' => null, 'activo' => true] + $ts;
            $r['id'] = DB::table('reglas_comision')->insertGetId($r);
        }
        unset($r);

        $productos = DB::table('productos')->get(['id', 'categoria_id', 'laboratorio_id'])->keyBy('id')->all();
        $porcentaje = function (object $vendedor, int $productoId) use ($reglas, $productos): array {
            $p = $productos[$productoId];
            $mejor = null;
            $puntaje = -1;
            foreach ($reglas as $r) {
                if ($r['vendedor_id'] && (int) $r['vendedor_id'] !== (int) $vendedor->id) {
                    continue;
                }
                $especificidad = match (true) {
                    $r['producto_id'] !== null => (int) $r['producto_id'] === (int) $p->id ? 3 : -1,
                    $r['laboratorio_id'] !== null => (int) $r['laboratorio_id'] === (int) $p->laboratorio_id ? 2 : -1,
                    $r['categoria_id'] !== null => (int) $r['categoria_id'] === (int) $p->categoria_id ? 1 : -1,
                    default => -1,
                };
                if ($especificidad >= 0 && $especificidad * 100 + $r['prioridad'] > $puntaje) {
                    $puntaje = $especificidad * 100 + $r['prioridad'];
                    $mejor = $r;
                }
            }

            return $mejor ? [$mejor['id'], (float) $mejor['porcentaje']] : [null, (float) $vendedor->comision_porcentaje];
        };

        // ---------- Comisiones ----------
        $comisiones = [];

        DB::table('venta_detalles')
            ->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id')
            ->join('vendedores', 'vendedores.id', '=', 'ventas.vendedor_id')
            ->where('ventas.estado', 'EMITIDA')
            ->whereIn('vendedores.base_comision', ['VENTA_NETA', 'UTILIDAD'])
            ->orderBy('venta_detalles.id')
            ->select('venta_detalles.*', 'ventas.vendedor_id', 'ventas.fecha_emision', 'ventas.tipo_comprobante')
            ->chunk(2000, function ($detalles) use (&$comisiones, $vendedores, $porcentaje) {
                foreach ($detalles as $d) {
                    $vendedor = $vendedores[$d->vendedor_id];
                    $signo = $d->tipo_comprobante === 'NOTA_CREDITO' ? -1 : 1;
                    if ($vendedor->base_comision === 'UTILIDAD') {
                        [$regla, $pct] = [null, (float) $vendedor->comision_porcentaje];
                        $base = $d->subtotal - $d->costo_unitario * $d->cantidad_unidades;
                    } else {
                        [$regla, $pct] = $porcentaje($vendedor, (int) $d->producto_id);
                        $base = (float) $d->subtotal;
                    }
                    $base = round($base * $signo, 2);
                    $comisiones[] = [
                        'vendedor_id' => $vendedor->id,
                        'venta_id' => $d->venta_id,
                        'venta_detalle_id' => $d->id,
                        'cobro_aplicacion_id' => null,
                        'regla_comision_id' => $regla,
                        'base_calculo' => $base,
                        'porcentaje' => $pct,
                        'monto' => round($base * $pct / 100, 2),
                        '_fecha' => $d->fecha_emision,
                    ];
                }
            });

        DB::table('cobro_aplicaciones')
            ->join('cobros', 'cobros.id', '=', 'cobro_aplicaciones.cobro_id')
            ->join('ventas', 'ventas.id', '=', 'cobro_aplicaciones.venta_id')
            ->join('vendedores', 'vendedores.id', '=', 'ventas.vendedor_id')
            ->where('cobros.estado', 'REGISTRADO')
            ->where('vendedores.base_comision', 'COBRADO')
            ->orderBy('cobro_aplicaciones.id')
            ->select('cobro_aplicaciones.id', 'cobro_aplicaciones.monto', 'cobro_aplicaciones.venta_id', 'ventas.vendedor_id', 'cobros.fecha')
            ->chunk(2000, function ($aplicaciones) use (&$comisiones, $vendedores) {
                foreach ($aplicaciones as $a) {
                    $vendedor = $vendedores[$a->vendedor_id];
                    $base = round($a->monto / 1.18, 2);
                    $comisiones[] = [
                        'vendedor_id' => $vendedor->id,
                        'venta_id' => $a->venta_id,
                        'venta_detalle_id' => null,
                        'cobro_aplicacion_id' => $a->id,
                        'regla_comision_id' => null,
                        'base_calculo' => $base,
                        'porcentaje' => (float) $vendedor->comision_porcentaje,
                        'monto' => round($base * $vendedor->comision_porcentaje / 100, 2),
                        '_fecha' => $a->fecha.' 18:00:00',
                    ];
                }
            });

        // ---------- Liquidaciones mensuales ----------
        $mesActual = $hoy->format('Y-m');
        $mesAnterior = $hoy->copy()->subMonthNoOverflow()->format('Y-m');
        $porMes = [];
        foreach ($comisiones as $i => $c) {
            $porMes[$c['vendedor_id']][substr($c['_fecha'], 0, 7)][] = $i;
        }
        $gerente = DB::table('users')->where('email', 'gerente@zenix.test')->value('id');

        ksort($porMes);
        foreach ($porMes as $vendedorId => $meses) {
            ksort($meses);
            foreach ($meses as $mes => $indices) {
                if ($mes >= $mesActual) {
                    foreach ($indices as $i) {
                        $comisiones[$i]['estado'] = 'PENDIENTE';
                        $comisiones[$i]['liquidacion_id'] = null;
                    }

                    continue;
                }

                $periodo = Carbon::createFromFormat('Y-m-d', $mes.'-01');
                $totalVentas = round(array_sum(array_map(fn ($i) => max(0, $comisiones[$i]['base_calculo']), $indices)), 2);
                $totalComision = round(array_sum(array_map(fn ($i) => $comisiones[$i]['monto'], $indices)), 2);
                $bono = $vendedores[$vendedorId]->meta_mensual && $totalVentas >= $vendedores[$vendedorId]->meta_mensual ? 200.00 : 0.00;
                $pagada = $mes < $mesAnterior;
                $fechaLiq = $periodo->copy()->addMonth()->setDay(3)->setTime(10, 0)->toDateTimeString();

                $serie = $this->serie('LIQUIDACION_COMISION');
                [, $ref] = $this->numerar($serie);
                $liquidacionId = DB::table('liquidaciones_comision')->insertGetId([
                    'serie_id' => $serie->id,
                    'numero' => $ref,
                    'vendedor_id' => $vendedorId,
                    'periodo_desde' => $periodo->toDateString(),
                    'periodo_hasta' => $periodo->copy()->endOfMonth()->toDateString(),
                    'total_ventas' => $totalVentas,
                    'total_comision' => $totalComision,
                    'ajustes' => $bono,
                    'total_pagar' => round($totalComision + $bono, 2),
                    'estado' => $pagada ? 'PAGADA' : 'APROBADA',
                    'fecha_pago' => $pagada ? $periodo->copy()->addMonth()->setDay(5)->toDateString() : null,
                    'user_id' => $gerente,
                ] + $this->ts($fechaLiq));

                foreach ($indices as $i) {
                    $comisiones[$i]['estado'] = 'LIQUIDADA';
                    $comisiones[$i]['liquidacion_id'] = $liquidacionId;
                }
            }
        }

        $filas = array_map(function ($c) {
            $fecha = $c['_fecha'];
            unset($c['_fecha']);

            return $c + ['created_at' => $fecha, 'updated_at' => $fecha];
        }, $comisiones);
        $this->insertarMasivo('comisiones', $filas);

        $this->guardarCorrelativos();
    }
}
