<?php

namespace App\Models\Inventario;

use App\Models\Productos\Producto;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Movimiento de inventario. No se edita ni se elimina: las anulaciones generan un movimiento inverso.
 * documento: compra, venta, transferencia o ajuste_inventario (alias del morph map en AppServiceProvider).
 */
#[Table('kardex')]
#[Fillable([
    'fecha', 'almacen_id', 'producto_id', 'lote_id', 'tipo_movimiento', 'documento_type', 'documento_id', 'documento_ref',
    'cantidad_entrada', 'cantidad_salida', 'saldo_cantidad', 'saldo_lote', 'costo_unitario', 'costo_total',
    'costo_promedio', 'saldo_valorizado', 'user_id', 'observacion',
])]
class Kardex extends Model
{
    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
            'cantidad_entrada' => 'decimal:3',
            'cantidad_salida' => 'decimal:3',
            'saldo_cantidad' => 'decimal:3',
            'saldo_lote' => 'decimal:3',
            'costo_unitario' => 'decimal:6',
            'costo_total' => 'decimal:2',
            'costo_promedio' => 'decimal:6',
            'saldo_valorizado' => 'decimal:2',
        ];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function documento(): MorphTo
    {
        return $this->morphTo();
    }
}
