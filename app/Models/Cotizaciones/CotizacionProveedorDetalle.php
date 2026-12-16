<?php

namespace App\Models\Cotizaciones;

use App\Models\Compras\OrdenCompraDetalle;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Terceros\Proveedor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * Oferta de un proveedor para un ítem solicitado (celda del comparativo).
 * precio_efectivo: por unidad mínima, en moneda base, descontando descuento y bonificación.
 */
#[Table('cotizacion_proveedor_detalles')]
#[Fillable([
    'cotizacion_id', 'solicitud_detalle_id', 'producto_id', 'producto_presentacion_id', 'cantidad_ofertada',
    'precio_unitario', 'descuento_porcentaje', 'bonificacion', 'precio_efectivo', 'fecha_vencimiento_ofertada',
    'dias_entrega', 'disponible', 'seleccionado', 'motivo_seleccion',
])]
class CotizacionProveedorDetalle extends Model
{
    protected function casts(): array
    {
        return [
            'cantidad_ofertada' => 'decimal:3',
            'precio_unitario' => 'decimal:6',
            'descuento_porcentaje' => 'decimal:2',
            'bonificacion' => 'decimal:3',
            'precio_efectivo' => 'decimal:6',
            'fecha_vencimiento_ofertada' => 'date',
            'dias_entrega' => 'integer',
            'disponible' => 'boolean',
            'seleccionado' => 'boolean',
        ];
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(CotizacionProveedor::class, 'cotizacion_id');
    }

    public function solicitudDetalle(): BelongsTo
    {
        return $this->belongsTo(SolicitudCotizacionDetalle::class, 'solicitud_detalle_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(ProductoPresentacion::class, 'producto_presentacion_id');
    }

    /** Proveedor que hizo la oferta (a través de la cotización). */
    public function proveedor(): HasOneThrough
    {
        return $this->hasOneThrough(Proveedor::class, CotizacionProveedor::class, 'id', 'id', 'cotizacion_id', 'proveedor_id');
    }

    public function ordenCompraDetalle(): HasOne
    {
        return $this->hasOne(OrdenCompraDetalle::class, 'cotizacion_detalle_id');
    }
}
