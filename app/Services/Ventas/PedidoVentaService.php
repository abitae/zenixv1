<?php

namespace App\Services\Ventas;

use App\Models\User;
use App\Models\Ventas\PedidoVenta;
use App\Services\Numerador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos de venta: BORRADOR → APROBADO (reserva stock por lote FEFO) → PARCIAL → FACTURADO.
 * VENCIDO y ANULADO liberan exactamente lo reservado. Al aprobar se valida el crédito del cliente.
 */
class PedidoVentaService
{
    use GuardaDocumentoVenta;

    public const BORRADOR = 'BORRADOR';

    public const APROBADO = 'APROBADO';

    public const PARCIAL = 'PARCIAL';

    public const FACTURADO = 'FACTURADO';

    public const VENCIDO = 'VENCIDO';

    public const ANULADO = 'ANULADO';

    public const ESTADOS = [self::BORRADOR, self::APROBADO, self::PARCIAL, self::FACTURADO, self::VENCIDO, self::ANULADO];

    /** Estados con reserva vigente y saldo por facturar. */
    public const FACTURABLES = [self::APROBADO, self::PARCIAL];

    public function __construct(
        protected Numerador $numerador,
        protected LineasVenta $lineas,
        private ReservaStock $reservas,
        private CreditoCliente $credito,
    ) {}

    public function guardar(?PedidoVenta $pedido, array $datos, User $usuario): PedidoVenta
    {
        return DB::transaction(function () use ($pedido, $datos, $usuario) {
            if ($pedido) {
                $pedido = $this->bloquear($pedido);
                $this->exigirEstado($pedido, [self::BORRADOR], 'editar');
                $this->comprobarVersion($pedido, $datos);
            }

            return $this->guardarDocumento($pedido, PedidoVenta::PEDIDO, 'PEDIDO', $datos, $usuario, self::BORRADOR);
        });
    }

    /** Pedido en borrador con la cabecera y las líneas de la cotización aceptada. */
    public function crearDesdeCotizacion(PedidoVenta $cotizacion, User $usuario): PedidoVenta
    {
        $cotizacion->load('detalles');

        return $this->guardarDocumento(null, PedidoVenta::PEDIDO, 'PEDIDO', [
            ...$cotizacion->only(['cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'lista_precio_id', 'moneda_id', 'condicion_pago', 'dias_credito', 'observacion']),
            'tipo_cambio' => (float) $cotizacion->tipo_cambio,
            'fecha' => now(),
            'origen_id' => $cotizacion->id,
            'items' => $cotizacion->detalles->sortBy('id')->map(fn ($d) => [
                ...$d->only(['producto_id', 'producto_presentacion_id', 'cantidad', 'precio_unitario', 'descuento']),
                'origen_detalle_id' => $d->id,
            ])->values()->all(),
        ], $usuario, self::BORRADOR);
    }

    /** Aprueba el pedido: valida crédito y reserva el stock de cada línea. */
    public function aprobar(PedidoVenta $pedido, User $usuario): PedidoVenta
    {
        return DB::transaction(function () use ($pedido, $usuario) {
            $pedido = $this->bloquear($pedido);
            $this->exigirEstado($pedido, [self::BORRADOR], 'aprobar');
            $detalles = $pedido->detalles()->with('producto:id,nombre')->orderBy('id')->get();
            if ($detalles->isEmpty()) {
                throw ValidationException::withMessages(['estado' => 'El pedido no tiene productos.']);
            }
            $this->credito->validar($pedido->cliente, $pedido->condicion_pago, (int) $pedido->moneda_id, (float) $pedido->total);

            foreach ($detalles as $i => $detalle) {
                $this->reservas->reservar($detalle, (int) $pedido->almacen_id, "items.$i.cantidad");
            }
            $pedido->update(['estado' => self::APROBADO, 'aprobado_por' => $usuario->id, 'aprobado_at' => now()]);

            return $pedido;
        });
    }

    public function anular(PedidoVenta $pedido, string $motivo): PedidoVenta
    {
        return DB::transaction(function () use ($pedido, $motivo) {
            $pedido = $this->bloquear($pedido);
            $this->exigirEstado($pedido, [self::BORRADOR, self::APROBADO, self::VENCIDO], 'anular');
            if ($pedido->ventas()->where('estado', '!=', 'ANULADA')->exists()) {
                throw ValidationException::withMessages(['estado' => 'El pedido tiene comprobantes emitidos; anúlelos primero.']);
            }
            $this->liberarTodo($pedido);
            $pedido->update(['estado' => self::ANULADO, 'motivo_anulacion' => $motivo]);
            $this->reabrirCotizacion($pedido);

            return $pedido;
        });
    }

    /**
     * Vence los pedidos aprobados sin facturar cuya validez pasó y libera su reserva.
     * Los pedidos con facturación parcial se mantienen hasta completarse o anularse.
     */
    public function vencerPendientes(): int
    {
        $ids = PedidoVenta::query()->pedidos()->where('estado', self::APROBADO)
            ->whereDate('valido_hasta', '<', today())->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $pedido = PedidoVenta::query()->lockForUpdate()->find($id);
                if ($pedido && $pedido->estado === self::APROBADO && $pedido->valido_hasta?->lt(today())) {
                    $this->liberarTodo($pedido);
                    $pedido->update(['estado' => self::VENCIDO]);
                }
            });
        }

        return $ids->count();
    }

    /**
     * Recalcula el estado del pedido según lo atendido (lo usa el comprobante al emitir o anular).
     * Al completarse se libera cualquier remanente de reserva.
     */
    public function actualizarAtencion(PedidoVenta $pedido): void
    {
        $detalles = $pedido->detalles()->get();
        $atendido = $detalles->sum(fn ($d) => (float) $d->cantidad_atendida);
        $completo = $detalles->every(fn ($d) => $d->pendiente() <= 0.0005);

        if ($completo) {
            $this->liberarTodo($pedido);
            $estado = self::FACTURADO;
        } else {
            $estado = $atendido > 0 ? self::PARCIAL : self::APROBADO;
        }
        $pedido->update(['estado' => $estado]);
    }

    private function liberarTodo(PedidoVenta $pedido): void
    {
        foreach ($pedido->detalles()->orderBy('id')->get() as $detalle) {
            $this->reservas->liberar($detalle);
        }
    }

    /** Si la cotización de origen quedó sin pedido vigente, vuelve a estar aceptada para convertirse de nuevo. */
    private function reabrirCotizacion(PedidoVenta $pedido): void
    {
        $cotizacion = $pedido->origen_id ? PedidoVenta::query()->lockForUpdate()->find($pedido->origen_id) : null;
        if ($cotizacion && $cotizacion->estado === CotizacionVentaService::CONVERTIDA
            && ! $cotizacion->derivados()->where('estado', '!=', self::ANULADO)->exists()) {
            $cotizacion->update(['estado' => CotizacionVentaService::ACEPTADA]);
        }
    }
}
