<?php

namespace App\Models\Comisiones;

use App\Models\Productos\Categoria;
use App\Models\Productos\Laboratorio;
use App\Models\Productos\Producto;
use App\Models\Terceros\Vendedor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Regla de comisión. Se aplica la más específica: producto → laboratorio → categoría (desempate por prioridad).
 * vendedor_id null = aplica a todos los vendedores.
 */
#[Table('reglas_comision')]
#[Fillable(['vendedor_id', 'categoria_id', 'laboratorio_id', 'producto_id', 'porcentaje', 'prioridad', 'vigente_desde', 'vigente_hasta', 'activo'])]
class ReglaComision extends Model
{
    protected function casts(): array
    {
        return [
            'porcentaje' => 'decimal:2',
            'prioridad' => 'integer',
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
            'activo' => 'boolean',
        ];
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function laboratorio(): BelongsTo
    {
        return $this->belongsTo(Laboratorio::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function comisiones(): HasMany
    {
        return $this->hasMany(Comision::class);
    }

    /** Activas y vigentes en la fecha indicada (hoy por defecto). */
    #[Scope]
    protected function vigentes(Builder $query, ?string $fecha = null): void
    {
        $fecha ??= now()->toDateString();
        $query->where('activo', true)
            ->where(fn (Builder $q) => $q->whereNull('vigente_desde')->orWhereDate('vigente_desde', '<=', $fecha))
            ->where(fn (Builder $q) => $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha));
    }
}
