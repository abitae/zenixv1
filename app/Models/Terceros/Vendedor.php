<?php

namespace App\Models\Terceros;

use App\Models\Comisiones\Comision;
use App\Models\Comisiones\LiquidacionComision;
use App\Models\Comisiones\ReglaComision;
use App\Models\Tesoreria\Cobro;
use App\Models\User;
use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\Venta;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Vendedor comisionista. base_comision: VENTA_NETA, COBRADO, UTILIDAD.
 */
#[Table('vendedores')]
#[Fillable(['user_id', 'codigo', 'nombres', 'numero_documento', 'telefono', 'comision_porcentaje', 'base_comision', 'meta_mensual', 'activo'])]
class Vendedor extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['comision_porcentaje' => 'decimal:2', 'meta_mensual' => 'decimal:2', 'activo' => 'boolean'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(PedidoVenta::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    public function reglasComision(): HasMany
    {
        return $this->hasMany(ReglaComision::class);
    }

    public function comisiones(): HasMany
    {
        return $this->hasMany(Comision::class);
    }

    public function liquidaciones(): HasMany
    {
        return $this->hasMany(LiquidacionComision::class);
    }
}
