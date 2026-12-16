<?php

namespace App\Models\Inventario;

use App\Models\Productos\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('transferencia_detalles')]
#[Fillable(['transferencia_id', 'producto_id', 'lote_id', 'cantidad', 'cantidad_recibida'])]
class TransferenciaDetalle extends Model
{
    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'cantidad_recibida' => 'decimal:3'];
    }

    public function transferencia(): BelongsTo
    {
        return $this->belongsTo(Transferencia::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }
}
