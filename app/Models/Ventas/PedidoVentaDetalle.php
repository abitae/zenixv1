<?php

namespace App\Models\Ventas;

use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Línea de cotización o pedido. cantidad y cantidad_atendida en la presentación; precio_unitario con IGV;
 * descuento en importe; subtotal = base imponible, total = subtotal + igv.
 */
#[Table('pedido_venta_detalles')]
#[Fillable([
    'pedido_id', 'origen_detalle_id', 'producto_id', 'producto_presentacion_id', 'cantidad', 'factor', 'cantidad_atendida',
    'precio_unitario', 'descuento', 'tipo_afectacion_igv', 'subtotal', 'igv', 'total',
])]
class PedidoVentaDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'factor' => 'decimal:3',
            'cantidad_atendida' => 'decimal:3',
            'precio_unitario' => 'decimal:6',
            'descuento' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class)->withTrashed();
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(ProductoPresentacion::class, 'producto_presentacion_id');
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_detalle_id');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(PedidoVentaReserva::class, 'pedido_detalle_id');
    }

    /** Cantidad pendiente de facturar, en la presentación. */
    public function pendiente(): float
    {
        return max(0, round((float) $this->cantidad - (float) $this->cantidad_atendida, 3));
    }
}
