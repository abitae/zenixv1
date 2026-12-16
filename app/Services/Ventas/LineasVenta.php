<?php

namespace App\Services\Ventas;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\TipoCambio;
use App\Models\Productos\ListaPrecio;
use App\Models\Productos\ListaPrecioDetalle;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Validation\ValidationException;

/**
 * Cálculo y validación de líneas de venta. Los precios incluyen IGV y el descuento es un importe de la línea:
 * total = cantidad × precio − descuento; subtotal (base) = total / (1 + IGV) si es gravado (afectación 10).
 */
class LineasVenta
{
    public static function igvPorcentaje(): float
    {
        return (float) (Empresa::actual()?->igv_porcentaje ?? 18);
    }

    /** Importes de una línea con precio con IGV. */
    public static function importes(float $cantidad, float $precio, float $descuento, string $afectacion, ?float $igvPorcentaje = null): array
    {
        $igvPorcentaje ??= self::igvPorcentaje();
        $total = round($cantidad * $precio - $descuento, 2);
        $subtotal = $afectacion === '10' ? round($total / (1 + $igvPorcentaje / 100), 2) : $total;

        return ['subtotal' => $subtotal, 'igv' => round($total - $subtotal, 2), 'total' => $total];
    }

    /** Totales de cabecera a partir de las líneas calculadas. */
    public static function totales(iterable $lineas): array
    {
        $t = ['op_gravada' => 0.0, 'op_exonerada' => 0.0, 'op_inafecta' => 0.0, 'subtotal' => 0.0, 'descuento' => 0.0, 'igv' => 0.0, 'total' => 0.0];
        foreach ($lineas as $l) {
            $clave = match ((string) $l['tipo_afectacion_igv']) {
                '20' => 'op_exonerada',
                '30' => 'op_inafecta',
                default => 'op_gravada',
            };
            $t[$clave] += (float) $l['subtotal'];
            $t['subtotal'] += (float) $l['subtotal'];
            $t['descuento'] += (float) $l['descuento'];
            $t['igv'] += (float) $l['igv'];
            $t['total'] += (float) $l['total'];
        }

        return array_map(fn ($v) => round($v, 2), $t);
    }

    /**
     * Valida y calcula las líneas de una cotización o pedido.
     *
     * @param  list<array{id?: ?int, producto_id: int, producto_presentacion_id: int, cantidad: float|string, precio_unitario: float|string, descuento?: float|string|null}>  $items
     * @return list<array<string, mixed>>
     */
    public function preparar(array $items, ?int $listaPrecioId, int $monedaId, float $tipoCambio, string $fecha): array
    {
        $presentaciones = ProductoPresentacion::query()
            ->whereIn('id', collect($items)->pluck('producto_presentacion_id'))
            ->get()->keyBy('id');
        $productos = Producto::query()->whereIn('id', collect($items)->pluck('producto_id'))->get()->keyBy('id');
        $minimos = $listaPrecioId
            ? ListaPrecioDetalle::query()->where('lista_precio_id', $listaPrecioId)
                ->whereIn('producto_presentacion_id', $presentaciones->keys())
                ->pluck('precio_minimo', 'producto_presentacion_id')
            : collect();
        $factorMinimo = $this->factorMoneda($listaPrecioId, $monedaId, $tipoCambio, $fecha);
        $igv = self::igvPorcentaje();

        $errores = [];
        $lineas = [];
        foreach (array_values($items) as $i => $item) {
            $producto = $productos[(int) $item['producto_id']] ?? null;
            $presentacion = $presentaciones[(int) $item['producto_presentacion_id']] ?? null;
            if (! $producto || ! $producto->activo) {
                $errores["items.$i.producto_id"] = 'El producto no existe o está inactivo.';

                continue;
            }
            if (! $presentacion || (int) $presentacion->producto_id !== (int) $producto->id || ! $presentacion->activo) {
                $errores["items.$i.producto_presentacion_id"] = 'La presentación no corresponde al producto o está inactiva.';

                continue;
            }

            $cantidad = round((float) $item['cantidad'], 3);
            $precio = round((float) $item['precio_unitario'], 6);
            $descuento = round((float) ($item['descuento'] ?? 0), 2);
            $bruto = round($cantidad * $precio, 2);
            if ($descuento > $bruto) {
                $errores["items.$i.descuento"] = 'El descuento supera el importe de la línea.';

                continue;
            }

            // Precio efectivo por presentación tras el descuento, frente al mínimo de la lista (convertido a la moneda del documento)
            $minimo = $minimos[$presentacion->id] ?? null;
            if ($minimo !== null && $factorMinimo !== null && $cantidad > 0) {
                $efectivo = ($bruto - $descuento) / $cantidad;
                $tope = round((float) $minimo * $factorMinimo, 6);
                if ($efectivo + 0.000001 < $tope) {
                    $errores["items.$i.precio_unitario"] = 'El precio con descuento ('.number_format($efectivo, 2).') es menor que el mínimo autorizado ('.number_format($tope, 2).').';

                    continue;
                }
            }

            $afectacion = (string) ($producto->tipo_afectacion_igv ?? '10');
            $lineas[] = [
                'id' => isset($item['id']) ? (int) $item['id'] : null,
                'producto_id' => $producto->id,
                'producto_presentacion_id' => $presentacion->id,
                'cantidad' => $cantidad,
                'factor' => (float) $presentacion->factor,
                'precio_unitario' => $precio,
                'descuento' => $descuento,
                'tipo_afectacion_igv' => $afectacion,
                ...self::importes($cantidad, $precio, $descuento, $afectacion, $igv),
            ];
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $lineas;
    }

    /**
     * Multiplicador para expresar los precios de la lista en la moneda del documento (null si no se puede comparar).
     */
    private function factorMoneda(?int $listaPrecioId, int $monedaId, float $tipoCambio, string $fecha): ?float
    {
        if (! $listaPrecioId) {
            return null;
        }
        $monedaLista = ListaPrecio::query()->whereKey($listaPrecioId)->value('moneda_id');
        if (! $monedaLista || (int) $monedaLista === $monedaId) {
            return 1.0;
        }
        if ($tipoCambio <= 0) {
            return null;
        }

        return TipoCambio::para((int) $monedaLista, substr($fecha, 0, 10)) / $tipoCambio;
    }
}
