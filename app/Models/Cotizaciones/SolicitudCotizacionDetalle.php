<?php

namespace App\Models\Cotizaciones;

use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Ítem solicitado. Sus ofertas forman una fila del comparativo producto por producto.
 */
#[Table('solicitud_cotizacion_detalles')]
#[Fillable(['solicitud_id', 'producto_id', 'producto_presentacion_id', 'cantidad', 'especificaciones'])]
class SolicitudCotizacionDetalle extends Model
{
    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCotizacion::class, 'solicitud_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(ProductoPresentacion::class, 'producto_presentacion_id');
    }

    /** Ofertas de todos los proveedores para este ítem. */
    public function ofertas(): HasMany
    {
        return $this->hasMany(CotizacionProveedorDetalle::class, 'solicitud_detalle_id');
    }

    /** Oferta adjudicada (seleccionado = true). */
    public function ofertaGanadora(): HasOne
    {
        return $this->hasOne(CotizacionProveedorDetalle::class, 'solicitud_detalle_id')->where('seleccionado', true);
    }

    /** Oferta disponible con menor precio efectivo. */
    public function mejorOferta(): HasOne
    {
        return $this->hasOne(CotizacionProveedorDetalle::class, 'solicitud_detalle_id')
            ->ofMany(['precio_efectivo' => 'min'], fn ($q) => $q->where('disponible', true)->whereNotNull('precio_efectivo'));
    }
}
