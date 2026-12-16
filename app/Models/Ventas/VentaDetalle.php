<?php

namespace App\Models\Ventas;

use App\Models\Comisiones\Comision;
use App\Models\Inventario\Lote;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Línea de venta por lote (asignado FEFO). cantidad en la presentación; cantidad_unidades = cantidad × factor.
 * costo_unitario queda congelado al momento de la venta (por unidad mínima).
 * En notas de crédito de descuento, cantidad y cantidad_unidades son 0 y el importe va en precio_unitario.
 */
#[Table('venta_detalles')]
#[Fillable([
    'venta_id', 'pedido_detalle_id', 'venta_detalle_referencia_id', 'producto_id', 'producto_presentacion_id', 'lote_id', 'cantidad', 'factor', 'cantidad_unidades',
    'precio_unitario', 'descuento', 'tipo_afectacion_igv', 'costo_unitario', 'subtotal', 'igv', 'total',
])]
class VentaDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'factor' => 'decimal:3',
            'cantidad_unidades' => 'decimal:3',
            'precio_unitario' => 'decimal:6',
            'descuento' => 'decimal:2',
            'costo_unitario' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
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

    public function pedidoDetalle(): BelongsTo
    {
        return $this->belongsTo(PedidoVentaDetalle::class, 'pedido_detalle_id');
    }

    /** Línea del comprobante original que modifica esta línea de nota de crédito. */
    public function referencia(): BelongsTo
    {
        return $this->belongsTo(self::class, 'venta_detalle_referencia_id');
    }

    /** Líneas de notas de crédito emitidas sobre esta línea. */
    public function notas(): HasMany
    {
        return $this->hasMany(self::class, 'venta_detalle_referencia_id');
    }

    public function comisiones(): HasMany
    {
        return $this->hasMany(Comision::class);
    }
}
