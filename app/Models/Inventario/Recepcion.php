<?php

namespace App\Models\Inventario;

use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Serie;
use App\Models\Terceros\Proveedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Nota de ingreso: recepción en almacén de la mercadería de una orden de compra.
 * estado: REGISTRADA, ANULADA. estado_facturacion: PENDIENTE, PARCIAL, FACTURADA.
 */
#[Table('recepciones')]
#[Fillable([
    'serie_id', 'numero', 'fecha', 'orden_compra_id', 'proveedor_id', 'almacen_id', 'guia_remision',
    'estado', 'estado_facturacion', 'user_id', 'observacion',
])]
class Recepcion extends Model
{
    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(RecepcionDetalle::class);
    }

    public function movimientosKardex(): MorphMany
    {
        return $this->morphMany(Kardex::class, 'documento');
    }
}
