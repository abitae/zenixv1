<?php

namespace App\Models\Compras;

use App\Models\Inventario\Lote;
use App\Models\Inventario\RecepcionDetalle;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de compra. cantidad en la presentación; cantidad_unidades = (cantidad + bonificación) × factor.
 * costo_unitario: por unidad mínima, en moneda base, incluyendo el efecto de la bonificación.
 */
#[Table('compra_detalles')]
#[Fillable([
    'compra_id', 'orden_compra_detalle_id', 'recepcion_detalle_id', 'producto_id', 'producto_presentacion_id', 'lote_id', 'numero_lote',
    'fecha_vencimiento', 'cantidad', 'factor', 'cantidad_unidades', 'bonificacion', 'precio_unitario', 'descuento',
    'costo_unitario', 'subtotal',
])]
class CompraDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'fecha_vencimiento' => 'date',
            'cantidad' => 'decimal:3',
            'factor' => 'decimal:3',
            'cantidad_unidades' => 'decimal:3',
            'bonificacion' => 'decimal:3',
            'precio_unitario' => 'decimal:6',
            'descuento' => 'decimal:2',
            'costo_unitario' => 'decimal:6',
            'subtotal' => 'decimal:2',
        ];
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    public function ordenCompraDetalle(): BelongsTo
    {
        return $this->belongsTo(OrdenCompraDetalle::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(ProductoPresentacion::class, 'producto_presentacion_id');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function recepcionDetalle(): BelongsTo
    {
        return $this->belongsTo(RecepcionDetalle::class);
    }
}
