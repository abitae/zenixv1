<?php

namespace App\Models\Terceros;

use App\Models\Productos\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Producto que ofrece un proveedor. Funciona como pivote de Producto↔Proveedor y como modelo propio.
 * ultimo_precio: por presentación de compra, sin IGV, en soles.
 */
#[Table('proveedor_productos')]
#[Fillable(['proveedor_id', 'producto_id', 'codigo_proveedor', 'ultimo_precio', 'fecha_ultimo_precio', 'preferido'])]
class ProveedorProducto extends Pivot
{
    public $incrementing = true;

    protected function casts(): array
    {
        return ['ultimo_precio' => 'decimal:4', 'fecha_ultimo_precio' => 'date', 'preferido' => 'boolean'];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
