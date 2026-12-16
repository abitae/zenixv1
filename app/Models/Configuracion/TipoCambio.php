<?php

namespace App\Models\Configuracion;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('tipos_cambio')]
#[Fillable(['moneda_id', 'fecha', 'compra', 'venta'])]
class TipoCambio extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'date', 'compra' => 'decimal:4', 'venta' => 'decimal:4'];
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    /**
     * Tipo de cambio (venta) de una moneda a la moneda base para una fecha: el del día o el último anterior.
     * Para la moneda base devuelve 1.
     */
    public static function para(int $monedaId, string $fecha): float
    {
        if (Moneda::base()?->id === $monedaId) {
            return 1.0;
        }

        $venta = static::query()
            ->where('moneda_id', $monedaId)
            ->whereDate('fecha', '<=', $fecha)
            ->orderByDesc('fecha')
            ->value('venta');

        return $venta ? (float) $venta : 1.0;
    }
}
