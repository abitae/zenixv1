<?php

namespace App\Models\Cotizaciones;

use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Terceros\Proveedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Solicitud de cotización a proveedores.
 * estado: BORRADOR, ENVIADA, EN_EVALUACION, ADJUDICADA, CERRADA, ANULADA.
 */
#[Table('solicitudes_cotizacion')]
#[Fillable(['serie_id', 'numero', 'fecha', 'fecha_limite', 'almacen_id', 'estado', 'user_id', 'observacion'])]
class SolicitudCotizacion extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'date', 'fecha_limite' => 'date'];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Ítems solicitados (filas del comparativo). */
    public function detalles(): HasMany
    {
        return $this->hasMany(SolicitudCotizacionDetalle::class, 'solicitud_id');
    }

    public function invitaciones(): HasMany
    {
        return $this->hasMany(SolicitudCotizacionProveedor::class, 'solicitud_id');
    }

    /** Proveedores invitados (columnas del comparativo). */
    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'solicitud_cotizacion_proveedores', 'solicitud_id')
            ->using(SolicitudCotizacionProveedor::class)
            ->withPivot(['id', 'proveedor_contacto_id', 'enviado_at', 'token_respuesta', 'estado'])
            ->withTimestamps();
    }

    public function cotizaciones(): HasMany
    {
        return $this->hasMany(CotizacionProveedor::class, 'solicitud_id');
    }

    public function ordenesCompra(): HasMany
    {
        return $this->hasMany(OrdenCompra::class, 'solicitud_cotizacion_id');
    }
}
