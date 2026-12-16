<?php

namespace App\Models\Tesoreria;

use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use App\Models\User;
use App\Models\Ventas\Venta;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cobro a un cliente; se aplica a una o varias ventas mediante CobroAplicacion.
 */
#[Table('cobros')]
#[Fillable([
    'serie_id', 'numero', 'fecha', 'cliente_id', 'vendedor_id', 'metodo_pago_id', 'referencia', 'moneda_id',
    'tipo_cambio', 'monto', 'estado', 'user_id', 'observacion',
])]
class Cobro extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'date', 'tipo_cambio' => 'decimal:4', 'monto' => 'decimal:2'];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** Vendedor que realizó el cobro. */
    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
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
        return $this->hasMany(CobroAplicacion::class);
    }

    public function ventas(): BelongsToMany
    {
        return $this->belongsToMany(Venta::class, 'cobro_aplicaciones')
            ->using(CobroAplicacion::class)
            ->withPivot(['id', 'monto'])
            ->withTimestamps();
    }
}
