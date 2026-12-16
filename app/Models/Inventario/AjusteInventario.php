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
 * Ajuste de inventario. motivo: INVENTARIO_INICIAL, INVENTARIO_FISICO, MERMA, VENCIDO, ROTURA, MUESTRA_MEDICA, OTRO.
 */
#[Table('ajustes_inventario')]
#[Fillable(['serie_id', 'numero', 'fecha', 'almacen_id', 'motivo', 'estado', 'user_id', 'aprobado_por', 'observacion'])]
class AjusteInventario extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'datetime'];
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

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(AjusteDetalle::class, 'ajuste_id');
    }

    public function movimientosKardex(): MorphMany
    {
        return $this->morphMany(Kardex::class, 'documento');
    }
}
