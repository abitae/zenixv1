<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Solicitudes de cotización de los últimos 60 días con su comparativo producto por producto.
 *  - La más reciente: ENVIADA (sin respuestas).
 *  - Las dos siguientes: EN_EVALUACION (cotizaciones recibidas, sin ganador).
 *  - El resto: ADJUDICADA, con ganador por ítem y órdenes de compra APROBADAS pendientes de recepción.
 */
class CotizacionProveedorSeeder extends Seeder
{
    use SeederHelpers;

    private const MOTIVOS = ['Vencimiento más largo', 'Menor tiempo de entrega', 'Mejores condiciones de pago', 'Proveedor con mejor historial de entregas'];

    public function run(): void
    {
        $hoy = Carbon::today();
        $principal = (int) DB::table('almacenes')->where('es_principal', true)->value('id');
        $usuarios = DB::table('users')->pluck('id', 'email')->all();
        $usd = (int) DB::table('monedas')->where('codigo', 'USD')->value('id');
        $tiposCambio = DB::table('tipos_cambio')->pluck('venta', 'fecha')->all();
        $proveedores = DB::table('proveedores')->get(['id', 'moneda_id', 'dias_credito'])->keyBy('id')->all();
        $contactos = DB::table('proveedor_contactos')->where('principal', true)->pluck('id', 'proveedor_id')->all();
        $presCompra = DB::table('producto_presentaciones')->where('es_compra', true)->get(['id', 'producto_id', 'factor', 'precio_venta'])->keyBy('producto_id')->all();

        $ofertas = [];
        foreach (DB::table('proveedor_productos')->get(['proveedor_id', 'producto_id', 'ultimo_precio']) as $o) {
            $ofertas[$o->producto_id][$o->proveedor_id] = (float) $o->ultimo_precio;
        }
        $productos = array_keys(array_filter($ofertas, fn ($o) => count($o) >= 2));

        $total = max(4, $this->n(10));
        $fechas = [];
        for ($i = 0; $i < $total; $i++) {
            $fechas[] = $hoy->copy()->subDays(mt_rand(1, 60));
        }
        usort($fechas, fn ($a, $b) => $b <=> $a); // más reciente primero

        DB::transaction(function () use ($fechas, $principal, $usuarios, $usd, $tiposCambio, $proveedores, $contactos, $presCompra, $ofertas, $productos) {
            foreach ($fechas as $i => $fecha) {
                $estado = match (true) {
                    $i === 0 => 'ENVIADA',
                    $i <= 2 => 'EN_EVALUACION',
                    default => 'ADJUDICADA',
                };
                $ts = $this->ts($fecha->copy()->setTime(9, 0)->toDateTimeString());
                $serie = $this->serie('SOLICITUD_COTIZACION');
                [, $ref] = $this->numerar($serie);

                $solicitudId = DB::table('solicitudes_cotizacion')->insertGetId([
                    'serie_id' => $serie->id,
                    'numero' => $ref,
                    'fecha' => $fecha->toDateString(),
                    'fecha_limite' => $fecha->copy()->addDays(3)->toDateString(),
                    'almacen_id' => $principal,
                    'estado' => $estado,
                    'user_id' => $usuarios['compras@zenix.test'],
                    'observacion' => 'Reposición de stock (datos de prueba)',
                ] + $ts);

                // Ítems solicitados
                $items = [];
                foreach ($this->elegirVarios($productos, mt_rand(5, 12)) as $productoId) {
                    $cantidad = mt_rand(5, 50);
                    $items[] = [
                        'id' => DB::table('solicitud_cotizacion_detalles')->insertGetId([
                            'solicitud_id' => $solicitudId,
                            'producto_id' => $productoId,
                            'producto_presentacion_id' => $presCompra[$productoId]->id,
                            'cantidad' => $cantidad,
                        ] + $ts),
                        'producto' => $productoId,
                        'cantidad' => $cantidad,
                    ];
                }

                // Proveedores invitados: los que más ítems ofrecen
                $frecuencia = [];
                foreach ($items as $it) {
                    foreach (array_keys($ofertas[$it['producto']]) as $p) {
                        $frecuencia[$p] = ($frecuencia[$p] ?? 0) + 1;
                    }
                }
                arsort($frecuencia);
                $invitados = array_slice(array_keys($frecuencia), 0, mt_rand(3, 4));
                while (count($invitados) < 3) {
                    $extra = (int) array_rand($proveedores);
                    if (! in_array($extra, $invitados, true)) {
                        $invitados[] = $extra;
                    }
                }

                $responden = $estado === 'ENVIADA' ? [] : array_values(array_filter($invitados, fn () => $this->chance(0.8)));
                if ($estado !== 'ENVIADA' && count($responden) < 2) {
                    $responden = array_slice($invitados, 0, 2);
                }

                foreach ($invitados as $p) {
                    DB::table('solicitud_cotizacion_proveedores')->insert([
                        'solicitud_id' => $solicitudId,
                        'proveedor_id' => $p,
                        'proveedor_contacto_id' => $contactos[$p] ?? null,
                        'enviado_at' => $ts['created_at'],
                        'token_respuesta' => Str::random(40),
                        'estado' => in_array($p, $responden, true) ? 'RESPONDIO' : ($estado === 'ENVIADA' ? 'PENDIENTE' : 'NO_RESPONDIO'),
                    ] + $ts);
                }

                // Cotizaciones recibidas
                $comparativo = []; // solicitud_detalle_id => [[detalle_id, precio_efectivo, proveedor, cotizacion], ...]
                foreach ($responden as $p) {
                    $fechaCot = $fecha->copy()->addDays(mt_rand(1, 3));
                    $tsCot = $this->ts($fechaCot->copy()->setTime(15, 0)->toDateTimeString());
                    $enDolares = (int) $proveedores[$p]->moneda_id === $usd;
                    $tc = $enDolares ? (float) ($tiposCambio[$fechaCot->toDateString()] ?? 3.75) : 1.0;
                    $diasEntrega = mt_rand(1, 7);

                    $cotizacionId = DB::table('cotizaciones_proveedor')->insertGetId([
                        'solicitud_id' => $solicitudId,
                        'proveedor_id' => $p,
                        'numero_proveedor' => 'COT-'.mt_rand(1000, 9999),
                        'fecha' => $fechaCot->toDateString(),
                        'valida_hasta' => $fechaCot->copy()->addDays(15)->toDateString(),
                        'moneda_id' => $proveedores[$p]->moneda_id,
                        'tipo_cambio' => $tc,
                        'condicion_pago' => $proveedores[$p]->dias_credito ? "CREDITO_{$proveedores[$p]->dias_credito}" : 'CONTADO',
                        'dias_entrega' => $diasEntrega,
                    ] + $tsCot);

                    $subtotal = 0;
                    foreach ($items as $it) {
                        $pres = $presCompra[$it['producto']];
                        $disponible = $this->chance(0.9);
                        $base = $ofertas[$it['producto']][$p] ?? $pres->precio_venta / 1.18 * 0.70 * $this->aleatorio(1.0, 1.15);
                        $precio = round($base * $this->aleatorio(0.9, 1.12) / $tc, 4);
                        $desc = $this->chance(0.3) ? $this->elegir([2, 3, 5]) : 0;
                        $bonif = $this->chance(0.2) ? floor($it['cantidad'] / 10) : 0;
                        $efectivo = $disponible
                            ? round($precio * (1 - $desc / 100) * $it['cantidad'] / ($it['cantidad'] + $bonif) / $pres->factor * $tc, 6)
                            : null;

                        $detalleId = DB::table('cotizacion_proveedor_detalles')->insertGetId([
                            'cotizacion_id' => $cotizacionId,
                            'solicitud_detalle_id' => $it['id'],
                            'producto_id' => $it['producto'],
                            'producto_presentacion_id' => $pres->id,
                            'cantidad_ofertada' => $disponible ? $it['cantidad'] : 0,
                            'precio_unitario' => $disponible ? $precio : 0,
                            'descuento_porcentaje' => $disponible ? $desc : 0,
                            'bonificacion' => $disponible ? $bonif : 0,
                            'precio_efectivo' => $efectivo,
                            'fecha_vencimiento_ofertada' => $disponible ? $fechaCot->copy()->addMonths(mt_rand(12, 36))->toDateString() : null,
                            'dias_entrega' => $disponible ? $diasEntrega : null,
                            'disponible' => $disponible,
                            'seleccionado' => false,
                        ] + $tsCot);

                        if ($disponible) {
                            $subtotal += $it['cantidad'] * $precio * (1 - $desc / 100);
                            $comparativo[$it['id']][] = ['detalle' => $detalleId, 'efectivo' => $efectivo, 'proveedor' => $p, 'precio' => $precio, 'producto' => $it['producto'], 'pres' => $pres->id, 'cantidad' => $it['cantidad'], 'desc' => $desc, 'moneda' => $proveedores[$p]->moneda_id, 'tc' => $tc];
                        }
                    }
                    $subtotal = round($subtotal, 2);
                    DB::table('cotizaciones_proveedor')->where('id', $cotizacionId)->update([
                        'subtotal' => $subtotal, 'igv' => round($subtotal * 0.18, 2), 'total' => round($subtotal * 1.18, 2),
                    ]);
                }

                if ($estado !== 'ADJUDICADA') {
                    continue;
                }

                // Adjudicación: el mejor precio efectivo por ítem (a veces el segundo, con motivo)
                $ganadores = [];
                foreach ($comparativo as $ofertasItem) {
                    usort($ofertasItem, fn ($a, $b) => $a['efectivo'] <=> $b['efectivo']);
                    $segundo = count($ofertasItem) > 1 && $this->chance(0.15);
                    $ganador = $ofertasItem[$segundo ? 1 : 0];
                    DB::table('cotizacion_proveedor_detalles')->where('id', $ganador['detalle'])->update([
                        'seleccionado' => true,
                        'motivo_seleccion' => $segundo ? $this->elegir(self::MOTIVOS) : null,
                    ]);
                    $ganadores[$ganador['proveedor']][] = $ganador;
                }

                // Órdenes de compra por proveedor ganador
                $tsOc = $this->ts($fecha->copy()->addDays(4)->setTime(11, 0)->toDateTimeString());
                foreach ($ganadores as $p => $lineas) {
                    $serieOc = $this->serie('ORDEN_COMPRA');
                    [, $refOc] = $this->numerar($serieOc);
                    $subtotal = round(array_sum(array_map(fn ($l) => $l['cantidad'] * $l['precio'] * (1 - $l['desc'] / 100), $lineas)), 2);
                    $ocId = DB::table('ordenes_compra')->insertGetId([
                        'serie_id' => $serieOc->id,
                        'numero' => $refOc,
                        'fecha' => substr($tsOc['created_at'], 0, 10),
                        'proveedor_id' => $p,
                        'almacen_id' => $principal,
                        'solicitud_cotizacion_id' => $solicitudId,
                        'moneda_id' => $lineas[0]['moneda'],
                        'tipo_cambio' => $lineas[0]['tc'],
                        'condicion_pago' => $proveedores[$p]->dias_credito ? "CREDITO_{$proveedores[$p]->dias_credito}" : 'CONTADO',
                        'fecha_entrega' => Carbon::parse($tsOc['created_at'])->addDays(5)->toDateString(),
                        'subtotal' => $subtotal,
                        'igv' => round($subtotal * 0.18, 2),
                        'total' => round($subtotal * 1.18, 2),
                        'estado' => 'APROBADA',
                        'user_id' => $usuarios['compras@zenix.test'],
                        'aprobado_por' => $usuarios['gerente@zenix.test'],
                    ] + $tsOc);

                    DB::table('orden_compra_detalles')->insert(array_map(fn ($l) => [
                        'orden_compra_id' => $ocId,
                        'producto_id' => $l['producto'],
                        'producto_presentacion_id' => $l['pres'],
                        'cotizacion_detalle_id' => $l['detalle'],
                        'cantidad' => $l['cantidad'],
                        'cantidad_recibida' => 0,
                        'precio_unitario' => $l['precio'],
                        'descuento' => round($l['cantidad'] * $l['precio'] * $l['desc'] / 100, 2),
                        'subtotal' => round($l['cantidad'] * $l['precio'] * (1 - $l['desc'] / 100), 2),
                    ] + $tsOc, $lineas));
                }
            }

            $this->guardarCorrelativos();
        });
    }
}
