<?php

namespace App\Models\Configuracion;

use App\Models\Inventario\Almacen;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Serie y correlativo de un tipo de documento. almacen_id null = serie global.
 * Obtener el siguiente número siempre dentro de una transacción con lockForUpdate().
 */
#[Table('series')]
#[Fillable(['almacen_id', 'tipo_documento', 'serie', 'correlativo', 'es_electronico', 'activo'])]
class Serie extends Model
{
    protected function casts(): array
    {
        return ['correlativo' => 'integer', 'es_electronico' => 'boolean', 'activo' => 'boolean'];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    #[Scope]
    protected function deTipo(Builder $query, string $tipo): void
    {
        $query->where('tipo_documento', $tipo);
    }
}
