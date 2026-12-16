<?php

namespace App\Models\Productos;

use App\Models\Configuracion\Moneda;
use App\Models\Terceros\Cliente;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('listas_precio')]
#[Fillable(['nombre', 'moneda_id', 'es_defecto', 'activo'])]
class ListaPrecio extends Model
{
    protected function casts(): array
    {
        return ['es_defecto' => 'boolean', 'activo' => 'boolean'];
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(ListaPrecioDetalle::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }
}
