<?php

namespace App\Services\Inventario;

use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Registra entradas y salidas de un lote en un almacén: actualiza stock_lotes y agrega la fila del kardex
 * con el saldo del producto, el saldo del lote y el costo promedio ponderado. Cantidades en unidad mínima.
 * Debe llamarse dentro de una transacción.
 */
class MovimientoInventario
{
    public function entrada(int $almacenId, Lote $lote, string $tipo, Model $documento, string $referencia, float $cantidad, float $costoUnitario, ?int $usuarioId, ?string $observacion = null): Kardex
    {
        return $this->mover($almacenId, $lote, $tipo, $documento, $referencia, $cantidad, 0.0, $costoUnitario, $usuarioId, $observacion);
    }

    /** Sale al costo indicado o, si es null, al costo promedio vigente. */
    public function salida(int $almacenId, Lote $lote, string $tipo, Model $documento, string $referencia, float $cantidad, ?float $costoUnitario, ?int $usuarioId, ?string $observacion = null): Kardex
    {
        return $this->mover($almacenId, $lote, $tipo, $documento, $referencia, 0.0, $cantidad, $costoUnitario, $usuarioId, $observacion);
    }

    private function mover(int $almacenId, Lote $lote, string $tipo, Model $documento, string $referencia, float $entrada, float $salida, ?float $costo, ?int $usuarioId, ?string $observacion): Kardex
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Los movimientos de inventario deben hacerse dentro de una transacción.');
        }

        // Bloquea el stock del producto en el almacén para calcular saldos consistentes
        $stockProducto = StockLote::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $lote->producto_id)
            ->lockForUpdate()
            ->get();

        $stock = $stockProducto->firstWhere('lote_id', $lote->id)
            ?? new StockLote(['almacen_id' => $almacenId, 'lote_id' => $lote->id, 'producto_id' => $lote->producto_id, 'cantidad' => 0, 'costo_unitario' => 0]);

        if ($salida > 0 && (float) $stock->cantidad + 0.0005 < $salida) {
            throw ValidationException::withMessages([
                'stock' => "Stock insuficiente del lote {$lote->numero_lote}: hay ".(float) $stock->cantidad." unidades y se necesitan {$salida}.",
            ]);
        }

        $ultimo = Kardex::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $lote->producto_id)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->first();

        $saldoAnterior = (float) $stockProducto->sum('cantidad');
        $valor = (float) ($ultimo?->saldo_valorizado ?? 0);
        $promedio = (float) ($ultimo?->costo_promedio ?? 0);

        if ($entrada > 0) {
            $costo ??= $promedio;
            $anterior = (float) $stock->cantidad;
            $stock->costo_unitario = $anterior + $entrada > 0
                ? round(($anterior * (float) $stock->costo_unitario + $entrada * $costo) / ($anterior + $entrada), 6)
                : $costo;
            $stock->cantidad = $anterior + $entrada;
            $valor += $entrada * $costo;
        } else {
            $costo ??= $promedio;
            $stock->cantidad = (float) $stock->cantidad - $salida;
            $valor = max(0, $valor - $salida * $costo);
        }
        $stock->save();

        $saldo = $saldoAnterior + $entrada - $salida;
        if ($saldo <= 0) {
            $valor = 0.0;
        }

        return Kardex::create([
            'fecha' => now(),
            'almacen_id' => $almacenId,
            'producto_id' => $lote->producto_id,
            'lote_id' => $lote->id,
            'tipo_movimiento' => $tipo,
            'documento_type' => $documento->getMorphClass(),
            'documento_id' => $documento->getKey(),
            'documento_ref' => $referencia,
            'cantidad_entrada' => $entrada,
            'cantidad_salida' => $salida,
            'saldo_cantidad' => round($saldo, 3),
            'saldo_lote' => round((float) $stock->cantidad, 3),
            'costo_unitario' => round($costo, 6),
            'costo_total' => round(($entrada ?: $salida) * $costo, 2),
            'costo_promedio' => round($saldo > 0 ? $valor / $saldo : $costo, 6),
            'saldo_valorizado' => round($valor, 2),
            'user_id' => $usuarioId,
            'observacion' => $observacion,
        ]);
    }
}
