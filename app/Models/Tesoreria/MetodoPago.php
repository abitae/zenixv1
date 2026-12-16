<?php

namespace App\Models\Tesoreria;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('metodos_pago')]
#[Fillable(['nombre', 'requiere_referencia', 'activo'])]
class MetodoPago extends Model
{
    protected function casts(): array
    {
        return ['requiere_referencia' => 'boolean', 'activo' => 'boolean'];
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }
}
