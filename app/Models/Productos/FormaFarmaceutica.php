<?php

namespace App\Models\Productos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('formas_farmaceuticas')]
#[Fillable(['nombre'])]
class FormaFarmaceutica extends Model
{
    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
