<?php

namespace App\Models\Configuracion;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('monedas')]
#[Fillable(['codigo', 'nombre', 'simbolo', 'es_base', 'activo'])]
class Moneda extends Model
{
    protected function casts(): array
    {
        return ['es_base' => 'boolean', 'activo' => 'boolean'];
    }

    public function tiposCambio(): HasMany
    {
        return $this->hasMany(TipoCambio::class);
    }

    public static function base(): ?self
    {
        return static::query()->where('es_base', true)->where('activo', true)->first();
    }
}
