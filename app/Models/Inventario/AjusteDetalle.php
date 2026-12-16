<?php

namespace App\Models\Inventario;

use App\Models\Productos\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('ajuste_detalles')]
#[Fillable(['ajuste_id', 'producto_id', 'lote_id', 'cantidad_sistema', 'cantidad_fisica', 'diferencia', 'costo_unitario'])]
class AjusteDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'cantidad_sistema' => 'decimal:3',
            'cantidad_fisica' => 'decimal:3',
            'diferencia' => 'decimal:3',
            'costo_unitario' => 'decimal:6',
        ];
    }

    public function ajuste(): BelongsTo
    {
        return $this->belongsTo(AjusteInventario::class, 'ajuste_id');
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
