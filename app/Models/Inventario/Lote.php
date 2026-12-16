<?php

namespace App\Models\Inventario;

use App\Models\Productos\Producto;
use App\Models\Terceros\Proveedor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote de un producto. estado: CUARENTENA, LIBERADO, BLOQUEADO, VENCIDO.
 */
#[Table('lotes')]
#[Fillable(['producto_id', 'numero_lote', 'fecha_fabricacion', 'fecha_vencimiento', 'estado', 'proveedor_id'])]
class Lote extends Model
{
    protected function casts(): array
    {
        return ['fecha_fabricacion' => 'date', 'fecha_vencimiento' => 'date'];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function stock(): HasMany
    {
        return $this->hasMany(StockLote::class);
    }

    public function kardex(): HasMany
    {
        return $this->hasMany(Kardex::class);
    }

    /** Liberados y no vencidos, ordenados FEFO (primero en vencer, primero en salir). */
    #[Scope]
    protected function vendibles(Builder $query): void
    {
        $query->where('estado', 'LIBERADO')
            ->whereDate('fecha_vencimiento', '>', now())
            ->orderBy('fecha_vencimiento');
    }

    #[Scope]
    protected function porVencer(Builder $query, int $dias = 90): void
    {
        $query->whereBetween('fecha_vencimiento', [now()->toDateString(), now()->addDays($dias)->toDateString()]);
    }
}
