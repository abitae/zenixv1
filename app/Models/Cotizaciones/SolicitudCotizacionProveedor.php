<?php

namespace App\Models\Cotizaciones;

use App\Models\Terceros\Proveedor;
use App\Models\Terceros\ProveedorContacto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Str;

/**
 * Proveedor invitado a una solicitud. estado: PENDIENTE, RESPONDIO, NO_RESPONDIO.
 */
#[Table('solicitud_cotizacion_proveedores')]
#[Fillable(['solicitud_id', 'proveedor_id', 'proveedor_contacto_id', 'enviado_at', 'token_respuesta', 'estado'])]
class SolicitudCotizacionProveedor extends Pivot
{
    public $incrementing = true;

    /** El token da acceso al portal del proveedor: nunca se serializa, solo se expone como URL donde corresponde. */
    protected $hidden = ['token_respuesta'];

    protected function casts(): array
    {
        return ['enviado_at' => 'datetime'];
    }

    /** Genera el token del enlace público para que el proveedor llene su cotización (si aún no tiene). */
    public function asegurarToken(): static
    {
        $this->token_respuesta ??= Str::random(48);

        return $this;
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCotizacion::class, 'solicitud_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(ProveedorContacto::class, 'proveedor_contacto_id');
    }
}
