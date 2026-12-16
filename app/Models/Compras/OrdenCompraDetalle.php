<?php

namespace App\Models\Compras;

use App\Models\Cotizaciones\CotizacionProveedorDetalle;
use App\Models\Inventario\RecepcionDetalle;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('orden_compra_detalles')]
#[Fillable([
    'orden_compra_id', 'producto_id', 'producto_presentacion_id', 'cotizacion_detalle_id', 'cantidad',
    'cantidad_recibida', 'precio_unitario', 'descuento', 'subtotal',
])]
class OrdenCompraDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
            'precio_unitario' => 'decimal:6',
            'descuento' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(ProductoPresentacion::class, 'producto_presentacion_id');
    }

    /** Oferta adjudicada que originó esta línea. */
    public function cotizacionDetalle(): BelongsTo
    {
        return $this->belongsTo(CotizacionProveedorDetalle::class, 'cotizacion_detalle_id');
    }

    /** Líneas de comprobantes de compra (incluye las compras antiguas que recibían directamente). */
    public function lineasCompra(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }

    /** Líneas de notas de ingreso que recibieron esta línea. */
    public function recepciones(): HasMany
    {
        return $this->hasMany(RecepcionDetalle::class);
    }

    protected function cantidadPendiente(): Attribute
    {
        return Attribute::get(fn () => max(0, (float) $this->cantidad - (float) $this->cantidad_recibida));
    }
}
