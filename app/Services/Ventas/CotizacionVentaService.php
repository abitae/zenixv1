<?php

namespace App\Services\Ventas;

use App\Models\User;
use App\Models\Ventas\PedidoVenta;
use App\Services\Numerador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cotizaciones al cliente: BORRADOR → ENVIADA → ACEPTADA | RECHAZADA | VENCIDA → CONVERTIDA (en pedido); ANULADA.
 * No reservan stock: solo informan el disponible. Editar una cotización enviada la devuelve a borrador.
 */
class CotizacionVentaService
{
    use GuardaDocumentoVenta;

    public const BORRADOR = 'BORRADOR';

    public const ENVIADA = 'ENVIADA';

    public const ACEPTADA = 'ACEPTADA';

    public const RECHAZADA = 'RECHAZADA';

    public const VENCIDA = 'VENCIDA';

    public const CONVERTIDA = 'CONVERTIDA';

    public const ANULADA = 'ANULADA';

    public const ESTADOS = [self::BORRADOR, self::ENVIADA, self::ACEPTADA, self::RECHAZADA, self::VENCIDA, self::CONVERTIDA, self::ANULADA];

    public const EDITABLES = [self::BORRADOR, self::ENVIADA];

    public function __construct(
        protected Numerador $numerador,
        protected LineasVenta $lineas,
        private PedidoVentaService $pedidos,
    ) {}

    public function guardar(?PedidoVenta $cotizacion, array $datos, User $usuario): PedidoVenta
    {
        return DB::transaction(function () use ($cotizacion, $datos, $usuario) {
            if ($cotizacion) {
                $cotizacion = $this->bloquear($cotizacion);
                $this->vencerSiCorresponde($cotizacion);
                $this->exigirEstado($cotizacion, self::EDITABLES, 'editar');
                $this->comprobarVersion($cotizacion, $datos);
            }

            return $this->guardarDocumento($cotizacion, PedidoVenta::COTIZACION, 'COTIZACION_VENTA', $datos, $usuario, self::BORRADOR);
        });
    }

    /** Registra que la cotización se entregó al cliente. */
    public function enviar(PedidoVenta $cotizacion): PedidoVenta
    {
        return DB::transaction(function () use ($cotizacion) {
            $cotizacion = $this->bloquear($cotizacion);
            $this->exigirEstado($cotizacion, [self::BORRADOR], 'enviar');
            if (! $cotizacion->detalles()->exists()) {
                throw ValidationException::withMessages(['estado' => 'Agregue al menos un producto antes de enviar la cotización.']);
            }
            if (! $cotizacion->cliente?->activo || $cotizacion->cliente?->trashed()) {
                throw ValidationException::withMessages(['estado' => 'El cliente está inactivo.']);
            }
            if ($cotizacion->valido_hasta && $cotizacion->valido_hasta->lt(today())) {
                throw ValidationException::withMessages(['estado' => 'La fecha de validez ya pasó. Edite la cotización para ampliarla.']);
            }
            $cotizacion->update(['estado' => self::ENVIADA, 'enviado_at' => now()]);

            return $cotizacion;
        });
    }

    public function aceptar(PedidoVenta $cotizacion): PedidoVenta
    {
        return $this->responder($cotizacion, self::ACEPTADA, null);
    }

    public function rechazar(PedidoVenta $cotizacion, string $motivo): PedidoVenta
    {
        return $this->responder($cotizacion, self::RECHAZADA, $motivo);
    }

    private function responder(PedidoVenta $cotizacion, string $estado, ?string $motivo): PedidoVenta
    {
        return DB::transaction(function () use ($cotizacion, $estado, $motivo) {
            $cotizacion = $this->bloquear($cotizacion);
            $this->vencerSiCorresponde($cotizacion);
            $this->exigirEstado($cotizacion, [self::ENVIADA], $estado === self::ACEPTADA ? 'aceptar' : 'rechazar');
            $cotizacion->update(['estado' => $estado, 'respondido_at' => now(), 'motivo_rechazo' => $motivo]);

            return $cotizacion;
        });
    }

    /**
     * Genera el pedido (en borrador) con las líneas de la cotización aceptada. Una cotización tiene como máximo
     * un pedido vigente; si ese pedido se anula, la cotización vuelve a quedar aceptada.
     */
    public function convertirEnPedido(PedidoVenta $cotizacion, User $usuario): PedidoVenta
    {
        return DB::transaction(function () use ($cotizacion, $usuario) {
            $cotizacion = $this->bloquear($cotizacion);
            $this->exigirEstado($cotizacion, [self::ACEPTADA], 'convertir');
            if ($cotizacion->derivados()->whereNotIn('estado', [PedidoVentaService::ANULADO])->exists()) {
                throw ValidationException::withMessages(['estado' => 'Esta cotización ya tiene un pedido vigente.']);
            }

            $pedido = $this->pedidos->crearDesdeCotizacion($cotizacion, $usuario);
            $cotizacion->update(['estado' => self::CONVERTIDA]);

            return $pedido;
        });
    }

    public function anular(PedidoVenta $cotizacion, string $motivo): PedidoVenta
    {
        return DB::transaction(function () use ($cotizacion, $motivo) {
            $cotizacion = $this->bloquear($cotizacion);
            $this->exigirEstado($cotizacion, [self::BORRADOR, self::ENVIADA, self::ACEPTADA, self::RECHAZADA, self::VENCIDA], 'anular');
            $cotizacion->update(['estado' => self::ANULADA, 'motivo_anulacion' => $motivo]);

            return $cotizacion;
        });
    }

    /** Copia la cotización como un borrador nuevo con fecha de hoy (útil para renovar una vencida o rechazada). */
    public function duplicar(PedidoVenta $cotizacion, User $usuario): PedidoVenta
    {
        return DB::transaction(function () use ($cotizacion, $usuario) {
            $cotizacion->load('detalles');

            return $this->guardarDocumento(null, PedidoVenta::COTIZACION, 'COTIZACION_VENTA', [
                ...$cotizacion->only(['cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'lista_precio_id', 'moneda_id', 'condicion_pago', 'dias_credito', 'observacion']),
                'fecha' => now(),
                'items' => $cotizacion->detalles->sortBy('id')->map(fn ($d) => $d->only(['producto_id', 'producto_presentacion_id', 'cantidad', 'precio_unitario', 'descuento']))->values()->all(),
            ], $usuario, self::BORRADOR);
        });
    }

    /** Marca como vencidas las cotizaciones enviadas cuya validez ya pasó. Devuelve cuántas cambió. */
    public function vencerPendientes(): int
    {
        return PedidoVenta::query()->cotizaciones()
            ->where('estado', self::ENVIADA)
            ->whereDate('valido_hasta', '<', today())
            ->update(['estado' => self::VENCIDA, 'updated_at' => now()]);
    }

    private function vencerSiCorresponde(PedidoVenta $cotizacion): void
    {
        if ($cotizacion->estado === self::ENVIADA && $cotizacion->valido_hasta?->lt(today())) {
            $cotizacion->update(['estado' => self::VENCIDA]);
        }
    }
}
