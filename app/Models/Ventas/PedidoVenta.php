<?php

namespace App\Models\Ventas;

use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Productos\ListaPrecio;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\ClienteDireccion;
use App\Models\Terceros\Vendedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pedido o cotización de venta. tipo: COTIZACION, PEDIDO.
 * estado: BORRADOR, APROBADO (reserva stock), FACTURADO, VENCIDO, ANULADO.
 */
#[Table('pedidos_venta')]
#[Fillable([
    'serie_id', 'numero', 'fecha', 'cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'lista_precio_id',
    'tipo', 'valido_hasta', 'subtotal', 'igv', 'total', 'estado', 'user_id', 'observacion',
])]
class PedidoVenta extends Model
{
    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
            'valido_hasta' => 'date',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function direccionEntrega(): BelongsTo
    {
        return $this->belongsTo(ClienteDireccion::class, 'cliente_direccion_id');
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoVentaDetalle::class, 'pedido_id');
    }

    /** Comprobantes con los que se facturó el pedido. */
    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'pedido_id');
    }
}
