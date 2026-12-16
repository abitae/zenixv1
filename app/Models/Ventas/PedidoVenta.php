<?php

namespace App\Models\Ventas;

use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Productos\ListaPrecio;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\ClienteDireccion;
use App\Models\Terceros\Vendedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cotización o pedido de venta (tipo: COTIZACION, PEDIDO). Precios con IGV; subtotal = base imponible.
 * Cotización: BORRADOR → ENVIADA → ACEPTADA | RECHAZADA | VENCIDA → CONVERTIDA; ANULADA. No reserva stock.
 * Pedido: BORRADOR → APROBADO (reserva por lote) → PARCIAL → FACTURADO; VENCIDO y ANULADO liberan la reserva.
 * origen_id: cotización de la que nació el pedido.
 */
#[Table('pedidos_venta')]
#[Fillable([
    'serie_id', 'numero', 'fecha', 'cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'lista_precio_id',
    'moneda_id', 'tipo_cambio', 'condicion_pago', 'dias_credito', 'tipo', 'origen_id', 'valido_hasta', 'subtotal',
    'descuento', 'igv', 'total', 'estado', 'user_id', 'observacion', 'enviado_at', 'respondido_at', 'motivo_rechazo',
    'motivo_anulacion', 'aprobado_por', 'aprobado_at',
])]
class PedidoVenta extends Model
{
    public const COTIZACION = 'COTIZACION';

    public const PEDIDO = 'PEDIDO';

    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
            'valido_hasta' => 'date',
            'tipo_cambio' => 'decimal:4',
            'dias_credito' => 'integer',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
            'enviado_at' => 'datetime',
            'respondido_at' => 'datetime',
            'aprobado_at' => 'datetime',
        ];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    public function direccionEntrega(): BelongsTo
    {
        return $this->belongsTo(ClienteDireccion::class, 'cliente_direccion_id');
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class)->withTrashed();
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoVentaDetalle::class, 'pedido_id');
    }

    /** Cotización que originó este pedido. */
    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_id');
    }

    /** Pedidos generados desde esta cotización. */
    public function derivados(): HasMany
    {
        return $this->hasMany(self::class, 'origen_id');
    }

    /** Comprobantes con los que se facturó el pedido. */
    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'pedido_id');
    }

    #[Scope]
    protected function cotizaciones(Builder $query): void
    {
        $query->where('tipo', self::COTIZACION);
    }

    #[Scope]
    protected function pedidos(Builder $query): void
    {
        $query->where('tipo', self::PEDIDO);
    }
}
