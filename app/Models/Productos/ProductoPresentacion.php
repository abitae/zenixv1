<?php

namespace App\Models\Productos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Presentación de venta/compra de un producto. factor = unidades mínimas que contiene.
 */
#[Table('producto_presentaciones')]
#[Fillable(['producto_id', 'unidad_medida_id', 'nombre', 'factor', 'codigo_barras', 'precio_venta', 'es_compra', 'es_venta', 'activo'])]
class ProductoPresentacion extends Model
{
    protected function casts(): array
    {
        return [
            'factor' => 'decimal:3',
            'precio_venta' => 'decimal:6',
            'es_compra' => 'boolean',
            'es_venta' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function preciosLista(): HasMany
    {
        return $this->hasMany(ListaPrecioDetalle::class);
    }

    /** Precio en la lista indicada; si no tiene, el precio base de la presentación. */
    public function precioEn(?int $listaPrecioId): string
    {
        $detalle = $listaPrecioId
            ? $this->preciosLista->firstWhere('lista_precio_id', $listaPrecioId)
            : null;

        return $detalle?->precio ?? $this->precio_venta;
    }
}
