<?php

namespace App\Models\Compras;

use App\Models\Configuracion\Moneda;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Terceros\Proveedor;
use App\Models\Tesoreria\PagoAplicacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Comprobante de compra del proveedor. tipo_comprobante: FACTURA, BOLETA, NOTA_VENTA, OTRO, NOTA_CREDITO, NOTA_DEBITO.
 * Las notas apuntan al comprobante que modifican con compra_referencia_id.
 */
#[Table('compras')]
#[Fillable([
    'proveedor_id', 'almacen_id', 'orden_compra_id', 'ingresa_stock', 'tipo_comprobante', 'serie', 'numero', 'compra_referencia_id',
    'fecha_emision', 'fecha_vencimiento_pago', 'moneda_id', 'tipo_cambio', 'subtotal', 'igv', 'total', 'saldo',
    'estado', 'estado_pago', 'user_id', 'observacion',
])]
class Compra extends Model
{
    protected function casts(): array
    {
        return [
            'fecha_emision' => 'date',
            'ingresa_stock' => 'boolean',
            'fecha_vencimiento_pago' => 'date',
            'tipo_cambio' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
            'saldo' => 'decimal:2',
        ];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Comprobante que modifica esta nota de crédito/débito. */
    public function referencia(): BelongsTo
    {
        return $this->belongsTo(self::class, 'compra_referencia_id');
    }

    /** Notas de crédito/débito emitidas sobre este comprobante. */
    public function notas(): HasMany
    {
        return $this->hasMany(self::class, 'compra_referencia_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }

    public function pagosAplicados(): HasMany
    {
        return $this->hasMany(PagoAplicacion::class);
    }

    public function movimientosKardex(): MorphMany
    {
        return $this->morphMany(Kardex::class, 'documento');
    }

    /** F001-1234 */
    protected function numeroCompleto(): Attribute
    {
        return Attribute::get(fn () => "{$this->serie}-{$this->numero}");
    }
}
