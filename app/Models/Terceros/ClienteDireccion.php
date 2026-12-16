<?php

namespace App\Models\Terceros;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('cliente_direcciones')]
#[Fillable(['cliente_id', 'nombre', 'direccion', 'ubigeo', 'contacto', 'telefono', 'principal'])]
class ClienteDireccion extends Model
{
    protected function casts(): array
    {
        return ['principal' => 'boolean'];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
