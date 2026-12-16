<?php

namespace App\Models\Terceros;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Moneda;
use App\Models\Cotizaciones\CotizacionProveedor;
use App\Models\Inventario\Lote;
use App\Models\Productos\Producto;
use App\Models\Tesoreria\Pago;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Table('proveedores')]
#[Fillable(['tipo_documento', 'numero_documento', 'razon_social', 'nombre_comercial', 'direccion', 'telefono', 'email', 'moneda_id', 'dias_credito', 'activo'])]
class Proveedor extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['dias_credito' => 'integer', 'activo' => 'boolean'];
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(ProveedorContacto::class);
    }

    public function contactoPrincipal(): HasOne
    {
        return $this->hasOne(ProveedorContacto::class)->where('principal', true);
    }

    public function proveedorProductos(): HasMany
    {
        return $this->hasMany(ProveedorProducto::class);
    }

    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'proveedor_productos')
            ->using(ProveedorProducto::class)
            ->withPivot(['codigo_proveedor', 'ultimo_precio', 'fecha_ultimo_precio', 'preferido'])
            ->withTimestamps();
    }

    public function cotizaciones(): HasMany
    {
        return $this->hasMany(CotizacionProveedor::class);
    }

    public function ordenesCompra(): HasMany
    {
        return $this->hasMany(OrdenCompra::class);
    }

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(Lote::class);
    }
}
