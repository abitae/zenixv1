<?php

namespace App\Models\Tesoreria;

use App\Models\Compras\Compra;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Parte de un pago aplicada a una compra.
 */
#[Table('pago_aplicaciones')]
#[Fillable(['pago_id', 'compra_id', 'monto'])]
class PagoAplicacion extends Pivot
{
    public $incrementing = true;

    protected function casts(): array
    {
        return ['monto' => 'decimal:2'];
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }
}
