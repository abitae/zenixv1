<?php

namespace App\Models\Inventario;

use App\Models\Configuracion\Serie;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Transferencia entre almacenes. estado: BORRADOR, EN_TRANSITO, RECIBIDA, ANULADA.
 */
#[Table('transferencias')]
#[Fillable(['serie_id', 'numero', 'fecha', 'almacen_origen_id', 'almacen_destino_id', 'estado', 'user_id', 'recibido_por', 'recibido_at', 'observacion'])]
class Transferencia extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'datetime', 'recibido_at' => 'datetime'];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function almacenOrigen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_origen_id');
    }

    public function almacenDestino(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_destino_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function receptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(TransferenciaDetalle::class);
    }

    public function movimientosKardex(): MorphMany
    {
        return $this->morphMany(Kardex::class, 'documento');
    }
}
