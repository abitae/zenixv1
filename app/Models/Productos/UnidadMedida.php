<?php

namespace App\Models\Productos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('unidades_medida')]
#[Fillable(['codigo', 'nombre'])]
class UnidadMedida extends Model
{
    public function presentaciones(): HasMany
    {
        return $this->hasMany(ProductoPresentacion::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'unidad_minima_id');
    }
}
