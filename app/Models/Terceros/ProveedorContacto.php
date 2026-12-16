<?php

namespace App\Models\Terceros;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('proveedor_contactos')]
#[Fillable(['proveedor_id', 'nombre', 'cargo', 'telefono', 'email', 'principal'])]
class ProveedorContacto extends Model
{
    protected function casts(): array
    {
        return ['principal' => 'boolean'];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }
}
