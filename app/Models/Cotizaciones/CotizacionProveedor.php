<?php

namespace App\Models\Cotizaciones;

use App\Models\Configuracion\Moneda;
use App\Models\Terceros\Proveedor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Respuesta (cotización) de un proveedor a una solicitud.
 */
#[Table('cotizaciones_proveedor')]
#[Fillable([
    'solicitud_id', 'proveedor_id', 'numero_proveedor', 'fecha', 'valida_hasta', 'moneda_id', 'tipo_cambio',
    'condicion_pago', 'dias_entrega', 'subtotal', 'igv', 'total', 'archivo',
])]
class CotizacionProveedor extends Model
{
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'valida_hasta' => 'date',
            'tipo_cambio' => 'decimal:4',
            'dias_entrega' => 'integer',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCotizacion::class, 'solicitud_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(CotizacionProveedorDetalle::class, 'cotizacion_id');
    }
}
