<?php

namespace App\Models\Inventario;

use App\Models\Configuracion\Serie;
use App\Models\User;
use App\Models\Ventas\Venta;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Almacén de una sucursal.
 */
#[Table('almacenes')]
#[Fillable(['codigo', 'nombre', 'direccion', 'ubigeo', 'codigo_establecimiento', 'responsable_id', 'es_principal', 'permite_venta', 'activo'])]
class Almacen extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['es_principal' => 'boolean', 'permite_venta' => 'boolean', 'activo' => 'boolean'];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    /** Usuarios con acceso a este almacén. */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'almacen_user');
    }

    public function series(): HasMany
    {
        return $this->hasMany(Serie::class);
    }

    public function stock(): HasMany
    {
        return $this->hasMany(StockLote::class);
    }

    public function kardex(): HasMany
    {
        return $this->hasMany(Kardex::class);
    }

    public function transferenciasSalida(): HasMany
    {
        return $this->hasMany(Transferencia::class, 'almacen_origen_id');
    }

    public function transferenciasEntrada(): HasMany
    {
        return $this->hasMany(Transferencia::class, 'almacen_destino_id');
    }

    public function ajustes(): HasMany
    {
        return $this->hasMany(AjusteInventario::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where('activo', true);
    }
}
