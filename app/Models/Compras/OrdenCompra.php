<?php

namespace App\Models\Compras;

use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Recepcion;
use App\Models\Terceros\Proveedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Orden de compra. estado: BORRADOR, APROBADA, PARCIAL, RECIBIDA, ANULADA.
 */
#[Table('ordenes_compra')]
#[Fillable([
    'serie_id', 'numero', 'fecha', 'proveedor_id', 'almacen_id', 'solicitud_cotizacion_id', 'moneda_id', 'tipo_cambio',
    'condicion_pago', 'fecha_entrega', 'subtotal', 'igv', 'total', 'estado', 'user_id', 'aprobado_por', 'observacion',
])]
class OrdenCompra extends Model
{
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'fecha_entrega' => 'date',
            'tipo_cambio' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function solicitudCotizacion(): BelongsTo
    {
        return $this->belongsTo(SolicitudCotizacion::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(OrdenCompraDetalle::class);
    }

    /** Comprobantes con los que se facturó la orden. */
    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class);
    }

    /** Notas de ingreso con las que el almacén recibió la orden. */
    public function recepciones(): HasMany
    {
        return $this->hasMany(Recepcion::class);
    }
}
