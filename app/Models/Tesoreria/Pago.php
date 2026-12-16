<?php

namespace App\Models\Tesoreria;

use App\Models\Compras\Compra;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Terceros\Proveedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pago a un proveedor; se aplica a una o varias compras mediante PagoAplicacion.
 */
#[Table('pagos')]
#[Fillable([
    'serie_id', 'numero', 'fecha', 'proveedor_id', 'metodo_pago_id', 'referencia', 'moneda_id', 'tipo_cambio',
    'monto', 'estado', 'user_id', 'observacion',
])]
class Pago extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'date', 'tipo_cambio' => 'decimal:4', 'monto' => 'decimal:2'];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function metodoPago(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(PagoAplicacion::class);
    }

    public function compras(): BelongsToMany
    {
        return $this->belongsToMany(Compra::class, 'pago_aplicaciones')
            ->using(PagoAplicacion::class)
            ->withPivot(['id', 'monto'])
            ->withTimestamps();
    }
}
