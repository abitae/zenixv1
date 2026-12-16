<?php

namespace App\Models\Ventas;

use App\Models\Inventario\Almacen;
use App\Models\Inventario\Lote;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stock que una línea de pedido aprobada retiene en un lote (unidad mínima). Su suma por lote forma parte de
 * stock_lotes.cantidad_reservada; se reduce al facturar y se elimina al liberar.
 */
#[Table('pedido_venta_reservas')]
#[Fillable(['pedido_detalle_id', 'almacen_id', 'lote_id', 'cantidad_unidades'])]
class PedidoVentaReserva extends Model
{
    protected function casts(): array
    {
        return ['cantidad_unidades' => 'decimal:3'];
    }

    public function detalle(): BelongsTo
    {
        return $this->belongsTo(PedidoVentaDetalle::class, 'pedido_detalle_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }
}
