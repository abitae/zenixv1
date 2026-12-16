<?php

namespace App\Models\Tesoreria;

use App\Models\Comisiones\Comision;
use App\Models\Ventas\Venta;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Parte de un cobro aplicada a una venta.
 */
#[Table('cobro_aplicaciones')]
#[Fillable(['cobro_id', 'venta_id', 'monto'])]
class CobroAplicacion extends Pivot
{
    public $incrementing = true;

    protected function casts(): array
    {
        return ['monto' => 'decimal:2'];
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    /** Comisiones generadas (vendedores con base COBRADO). */
    public function comisiones(): HasMany
    {
        return $this->hasMany(Comision::class, 'cobro_aplicacion_id');
    }
}
