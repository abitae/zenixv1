<?php

namespace App\Models\Inventario;

use App\Models\Compras\CompraDetalle;
use App\Models\Compras\OrdenCompraDetalle;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Línea recibida. cantidad en la presentación; cantidad_unidades = (cantidad + bonificación) × factor.
 * costo_unitario: por unidad mínima, en moneda base, valorizado al precio de la orden de compra.
 * cantidad_facturada: parte de cantidad ya incluida en comprobantes de compra vigentes.
 */
#[Table('recepcion_detalles')]
#[Fillable([
    'recepcion_id', 'orden_compra_detalle_id', 'producto_id', 'producto_presentacion_id', 'lote_id', 'cantidad',
    'bonificacion', 'factor', 'cantidad_unidades', 'costo_unitario', 'cantidad_facturada',
])]
class RecepcionDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'bonificacion' => 'decimal:3',
            'factor' => 'decimal:3',
            'cantidad_unidades' => 'decimal:3',
            'costo_unitario' => 'decimal:6',
            'cantidad_facturada' => 'decimal:3',
        ];
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(Recepcion::class);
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

    public function compraDetalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }

    /** Cantidad (en la presentación) que falta facturar. */
    public function porFacturar(): float
    {
        return round((float) $this->cantidad - (float) $this->cantidad_facturada, 3);
    }
}
