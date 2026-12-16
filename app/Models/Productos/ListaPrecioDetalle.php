<?php

namespace App\Models\Productos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('lista_precio_detalles')]
#[Fillable(['lista_precio_id', 'producto_presentacion_id', 'precio', 'precio_minimo'])]
class ListaPrecioDetalle extends Model
{
    protected function casts(): array
    {
        return ['precio' => 'decimal:6', 'precio_minimo' => 'decimal:6'];
    }

    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class);
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(ProductoPresentacion::class, 'producto_presentacion_id');
    }
}
