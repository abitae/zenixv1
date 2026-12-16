<?php

namespace App\Models\Terceros;

use App\Models\Productos\ListaPrecio;
use App\Models\Tesoreria\Cobro;
use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\Venta;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cliente. tipo_cliente: FARMACIA, BOTICA, CLINICA, HOSPITAL, DISTRIBUIDOR, PUBLICO.
 */
#[Table('clientes')]
#[Fillable([
    'tipo_documento', 'numero_documento', 'razon_social', 'tipo_cliente', 'autorizacion_digemid', 'direccion_fiscal',
    'ubigeo', 'telefono', 'email', 'lista_precio_id', 'vendedor_id', 'condicion_pago', 'limite_credito',
    'dias_credito', 'bloqueado', 'activo',
])]
class Cliente extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'limite_credito' => 'decimal:2',
            'dias_credito' => 'integer',
            'bloqueado' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class);
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
    }

    public function direcciones(): HasMany
    {
        return $this->hasMany(ClienteDireccion::class);
    }

    public function direccionPrincipal(): HasOne
    {
        return $this->hasOne(ClienteDireccion::class)->where('principal', true);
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

    /** Saldo de comprobantes emitidos en la moneda indicada. */
    public function deudaPendiente(string $codigo = 'PEN'): float
    {
        return (float) $this->ventas()->where('estado', 'EMITIDA')->whereHas('moneda', fn ($m) => $m->where('codigo', $codigo))->sum('saldo');
    }
}
