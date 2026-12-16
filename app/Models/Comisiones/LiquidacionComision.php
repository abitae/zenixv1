<?php

namespace App\Models\Comisiones;

use App\Models\Configuracion\Serie;
use App\Models\Terceros\Vendedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Liquidación de comisiones de un vendedor por periodo. estado: BORRADOR, APROBADA, PAGADA.
 */
#[Table('liquidaciones_comision')]
#[Fillable([
    'serie_id', 'numero', 'vendedor_id', 'periodo_desde', 'periodo_hasta', 'total_ventas', 'total_comision',
    'ajustes', 'total_pagar', 'estado', 'fecha_pago', 'user_id',
])]
class LiquidacionComision extends Model
{
    protected function casts(): array
    {
        return [
            'periodo_desde' => 'date',
            'periodo_hasta' => 'date',
            'total_ventas' => 'decimal:2',
            'total_comision' => 'decimal:2',
            'ajustes' => 'decimal:2',
            'total_pagar' => 'decimal:2',
            'fecha_pago' => 'date',
        ];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function comisiones(): HasMany
    {
        return $this->hasMany(Comision::class, 'liquidacion_id');
    }
}
