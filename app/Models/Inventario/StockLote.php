<?php

namespace App\Models\Inventario;

use App\Models\Productos\Producto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo materializado de un lote en un almacén (en unidad mínima). Solo lo modifica el servicio de inventario.
 */
#[Table('stock_lotes')]
#[Fillable(['almacen_id', 'lote_id', 'producto_id', 'cantidad', 'cantidad_reservada', 'costo_unitario'])]
class StockLote extends Model
{
    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3', 'cantidad_reservada' => 'decimal:3', 'costo_unitario' => 'decimal:6'];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** cantidad − cantidad_reservada */
    protected function disponible(): Attribute
    {
        return Attribute::get(fn () => (float) $this->cantidad - (float) $this->cantidad_reservada);
    }
}
