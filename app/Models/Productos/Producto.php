<?php

namespace App\Models\Productos;

use App\Models\Comisiones\ReglaComision;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\Terceros\Proveedor;
use App\Models\Terceros\ProveedorProducto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Producto farmacéutico. El stock se maneja en su unidad mínima (presentación con factor 1).
 */
#[Table('productos')]
#[Fillable([
    'codigo', 'codigo_digemid', 'nombre', 'principio_activo', 'concentracion', 'categoria_id', 'laboratorio_id',
    'forma_farmaceutica_id', 'unidad_minima_id', 'registro_sanitario', 'vencimiento_registro', 'tipo_afectacion_igv',
    'condicion_venta', 'controlado', 'condicion_almacenamiento', 'temperatura_min', 'temperatura_max',
    'stock_minimo', 'stock_maximo', 'imagen', 'activo',
])]
class Producto extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'vencimiento_registro' => 'date',
            'controlado' => 'boolean',
            'temperatura_min' => 'decimal:2',
            'temperatura_max' => 'decimal:2',
            'stock_minimo' => 'decimal:3',
            'stock_maximo' => 'decimal:3',
            'activo' => 'boolean',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function laboratorio(): BelongsTo
    {
        return $this->belongsTo(Laboratorio::class);
    }

    public function formaFarmaceutica(): BelongsTo
    {
        return $this->belongsTo(FormaFarmaceutica::class);
    }

    public function unidadMinima(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_minima_id');
    }

    public function presentaciones(): HasMany
    {
        return $this->hasMany(ProductoPresentacion::class)->orderBy('factor');
    }

    public function presentacionCompra(): HasOne
    {
        return $this->hasOne(ProductoPresentacion::class)->where('es_compra', true);
    }

    public function presentacionVenta(): HasOne
    {
        return $this->hasOne(ProductoPresentacion::class)->where('es_venta', true);
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(Lote::class);
    }

    public function stock(): HasMany
    {
        return $this->hasMany(StockLote::class);
    }

    public function kardex(): HasMany
    {
        return $this->hasMany(Kardex::class);
    }

    public function proveedorProductos(): HasMany
    {
        return $this->hasMany(ProveedorProducto::class);
    }

    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'proveedor_productos')
            ->using(ProveedorProducto::class)
            ->withPivot(['codigo_proveedor', 'ultimo_precio', 'fecha_ultimo_precio', 'preferido'])
            ->withTimestamps();
    }

    public function reglasComision(): HasMany
    {
        return $this->hasMany(ReglaComision::class);
    }

    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** Búsqueda por código, nombre o principio activo. */
    #[Scope]
    protected function buscar(Builder $query, ?string $texto): void
    {
        $query->when($texto, fn (Builder $q) => $q->where(fn (Builder $w) => $w
            ->where('codigo', 'like', "%{$texto}%")
            ->orWhere('nombre', 'like', "%{$texto}%")
            ->orWhere('principio_activo', 'like', "%{$texto}%")));
    }
}
