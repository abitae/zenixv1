<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Requerimientos de compra en BORRADOR (aún no enviados a los proveedores), uno por sucursal activa.
 *  - Productos: primero los que están por debajo del stock mínimo en la sucursal; se completa con otros
 *    que tengan al menos un proveedor. Cantidad en la presentación de compra.
 *  - Proveedores invitados: los que más productos del requerimiento ofrecen, sin enviar (PENDIENTE).
 *  - El último borrador queda sin proveedores, como un requerimiento a medio preparar.
 */
class RequerimientoBorradorSeeder extends Seeder
{
    use SeederHelpers;

    private const OBSERVACIONES = [
        'Reposición de productos bajo stock mínimo',
        'Pedido quincenal de la sucursal',
        'Compra para campaña de temporada',
        'Reposición urgente de antibióticos y analgésicos',
        null,
    ];

    private const ESPECIFICACIONES = [
        'Vencimiento mínimo 18 meses',
        'Un solo lote por entrega',
        'Entregar con certificado de análisis',
        'Cadena de frío',
    ];

    public function run(): void
    {
        $hoy = Carbon::today();
        $usuario = DB::table('users')->where('email', 'compras@zenix.test')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');
        $almacenes = DB::table('almacenes')->where('activo', true)->orderBy('id')->get(['id', 'nombre']);
        $contactos = DB::table('proveedor_contactos')->where('principal', true)->pluck('id', 'proveedor_id')->all();

        $presCompra = DB::table('producto_presentaciones')
            ->where('es_compra', true)->where('activo', true)
            ->get(['id', 'producto_id', 'factor'])->keyBy('producto_id')->all();

        // Proveedores que venden cada producto
        $ofertas = [];
        foreach (DB::table('proveedor_productos')->get(['proveedor_id', 'producto_id']) as $o) {
            $ofertas[$o->producto_id][] = (int) $o->proveedor_id;
        }
        $cotizables = array_values(array_filter(
            array_keys($ofertas),
            fn ($id) => isset($presCompra[$id]),
        ));

        if (! $almacenes->count() || ! $cotizables) {
            return;
        }

        $minimos = DB::table('productos')->where('activo', true)->where('stock_minimo', '>', 0)
            ->whereIn('id', $cotizables)->pluck('stock_minimo', 'id')->all();

        DB::transaction(function () use ($hoy, $usuario, $almacenes, $contactos, $presCompra, $ofertas, $cotizables, $minimos) {
            foreach ($almacenes as $i => $almacen) {
                $fecha = $hoy->copy()->subDays($i % 3);
                $ts = $this->ts($fecha->copy()->setTime(8 + $i, 30)->toDateTimeString());
                $serie = $this->serie('SOLICITUD_COTIZACION');
                [, $numero] = $this->numerar($serie);

                $solicitudId = DB::table('solicitudes_cotizacion')->insertGetId([
                    'serie_id' => $serie->id,
                    'numero' => $numero,
                    'fecha' => $fecha->toDateString(),
                    'fecha_limite' => $fecha->copy()->addDays(mt_rand(3, 7))->toDateString(),
                    'almacen_id' => $almacen->id,
                    'estado' => 'BORRADOR',
                    'user_id' => $usuario,
                    'observacion' => $this->elegir(self::OBSERVACIONES),
                ] + $ts);

                // Stock actual de la sucursal (en unidad mínima)
                $stock = DB::table('stock_lotes')->where('almacen_id', $almacen->id)
                    ->groupBy('producto_id')->selectRaw('producto_id, sum(cantidad) as total')
                    ->pluck('total', 'producto_id')->all();

                $bajoMinimo = array_keys(array_filter($minimos, fn ($min, $id) => (float) ($stock[$id] ?? 0) < (float) $min, ARRAY_FILTER_USE_BOTH));
                shuffle($bajoMinimo);

                $cantidadItems = mt_rand(4, 10);
                $productos = array_slice($bajoMinimo, 0, $cantidadItems);
                if (count($productos) < $cantidadItems) {
                    $resto = array_values(array_diff($cotizables, $productos));
                    $productos = [...$productos, ...$this->elegirVarios($resto, $cantidadItems - count($productos))];
                }

                foreach ($productos as $productoId) {
                    $presentacion = $presCompra[$productoId];
                    $faltante = max(0, (float) ($minimos[$productoId] ?? 0) * 2 - (float) ($stock[$productoId] ?? 0));
                    $cantidad = $faltante > 0
                        ? max(1, (int) ceil($faltante / max(1, (float) $presentacion->factor)))
                        : mt_rand(2, 30);

                    DB::table('solicitud_cotizacion_detalles')->insert([
                        'solicitud_id' => $solicitudId,
                        'producto_id' => $productoId,
                        'producto_presentacion_id' => $presentacion->id,
                        'cantidad' => $cantidad,
                        'especificaciones' => $this->chance(0.2) ? $this->elegir(self::ESPECIFICACIONES) : null,
                    ] + $ts);
                }

                // El último borrador queda sin proveedores: todavía se está preparando
                if ($i === $almacenes->count() - 1) {
                    continue;
                }

                $frecuencia = [];
                foreach ($productos as $productoId) {
                    foreach ($ofertas[$productoId] ?? [] as $proveedorId) {
                        $frecuencia[$proveedorId] = ($frecuencia[$proveedorId] ?? 0) + 1;
                    }
                }
                arsort($frecuencia);

                foreach (array_slice(array_keys($frecuencia), 0, mt_rand(2, 4)) as $proveedorId) {
                    DB::table('solicitud_cotizacion_proveedores')->insert([
                        'solicitud_id' => $solicitudId,
                        'proveedor_id' => $proveedorId,
                        'proveedor_contacto_id' => $contactos[$proveedorId] ?? null,
                        'enviado_at' => null,
                        'estado' => 'PENDIENTE',
                    ] + $ts);
                }
            }

            $this->guardarCorrelativos();
        });
    }
}
