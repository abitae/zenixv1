<?php

namespace App\Services\Ventas;

use App\Models\Inventario\StockLote;
use App\Models\Ventas\PedidoVentaDetalle;
use App\Models\Ventas\PedidoVentaReserva;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reserva de stock por lote para las líneas de pedido. Toma lotes liberados y vigentes por FEFO con disponible
 * (cantidad − reservada), suma la reserva en stock_lotes y la registra en pedido_venta_reservas.
 * Bloquea el stock del producto en el almacén igual que MovimientoInventario. Debe llamarse dentro de una transacción.
 */
class ReservaStock
{
    /**
     * Lotes vendibles del producto en el almacén, bloqueados y ordenados FEFO.
     *
     * @return Collection<int, StockLote>
     */
    public function lotesVendibles(int $almacenId, int $productoId): Collection
    {
        $this->exigirTransaccion();
        $stock = StockLote::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $productoId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return $stock->load('lote')
            ->filter(fn (StockLote $s) => $s->lote && $s->lote->estado === 'LIBERADO' && $s->lote->fecha_vencimiento->gt(today()))
            ->sortBy(fn (StockLote $s) => $s->lote->fecha_vencimiento->format('Ymd').str_pad((string) $s->lote_id, 10, '0', STR_PAD_LEFT))
            ->values();
    }

    /** Reserva la cantidad pendiente de la línea (en unidad mínima). */
    public function reservar(PedidoVentaDetalle $detalle, int $almacenId, string $campoError): void
    {
        $falta = round($detalle->pendiente() * (float) $detalle->factor - (float) $detalle->reservas()->sum('cantidad_unidades'), 3);
        if ($falta <= 0) {
            return;
        }

        $lotes = $this->lotesVendibles($almacenId, (int) $detalle->producto_id);
        $libre = round($lotes->sum(fn (StockLote $s) => max(0, (float) $s->cantidad - (float) $s->cantidad_reservada)), 3);
        if ($libre + 0.0005 < $falta) {
            $nombre = $detalle->producto?->nombre ?? 'el producto';
            throw ValidationException::withMessages([$campoError => "Stock disponible insuficiente de {$nombre}: hay ".(float) $libre.' unidades y se necesitan '.(float) $falta.'.']);
        }

        foreach ($lotes as $stock) {
            if ($falta <= 0.0005) {
                break;
            }
            $toma = round(min(max(0, (float) $stock->cantidad - (float) $stock->cantidad_reservada), $falta), 3);
            if ($toma <= 0) {
                continue;
            }
            $stock->cantidad_reservada = round((float) $stock->cantidad_reservada + $toma, 3);
            $stock->save();

            $reserva = PedidoVentaReserva::query()->firstOrNew(['pedido_detalle_id' => $detalle->id, 'lote_id' => $stock->lote_id], ['almacen_id' => $almacenId, 'cantidad_unidades' => 0]);
            $reserva->cantidad_unidades = round((float) $reserva->cantidad_unidades + $toma, 3);
            $reserva->save();
            $falta = round($falta - $toma, 3);
        }
    }

    /** Libera toda la reserva de la línea. */
    public function liberar(PedidoVentaDetalle $detalle): void
    {
        foreach ($detalle->reservas()->orderBy('id')->get() as $reserva) {
            $this->descontar($reserva, (float) $reserva->cantidad_unidades);
        }
    }

    /**
     * Resta unidades de una reserva (al facturar o liberar) y de stock_lotes.cantidad_reservada.
     * Elimina la reserva cuando queda en cero.
     */
    public function descontar(PedidoVentaReserva $reserva, float $unidades): void
    {
        $this->exigirTransaccion();
        $stock = StockLote::query()->where('almacen_id', $reserva->almacen_id)->where('lote_id', $reserva->lote_id)->lockForUpdate()->first();
        if ($stock) {
            $stock->cantidad_reservada = max(0, round((float) $stock->cantidad_reservada - $unidades, 3));
            $stock->save();
        }
        $resto = round((float) $reserva->cantidad_unidades - $unidades, 3);
        $resto <= 0.0005 ? $reserva->delete() : $reserva->update(['cantidad_unidades' => $resto]);
    }

    /** Vuelve a reservar unidades en un lote concreto (anulación de un comprobante que facturó el pedido). */
    public function restituir(PedidoVentaDetalle $detalle, int $almacenId, int $loteId, float $unidades): void
    {
        $this->exigirTransaccion();
        $stock = StockLote::query()->where('almacen_id', $almacenId)->where('lote_id', $loteId)->lockForUpdate()->first();
        if (! $stock) {
            return;
        }
        $toma = round(min($unidades, max(0, (float) $stock->cantidad - (float) $stock->cantidad_reservada)), 3);
        if ($toma <= 0) {
            return;
        }
        $stock->cantidad_reservada = round((float) $stock->cantidad_reservada + $toma, 3);
        $stock->save();
        $reserva = PedidoVentaReserva::query()->firstOrNew(['pedido_detalle_id' => $detalle->id, 'lote_id' => $loteId], ['almacen_id' => $almacenId, 'cantidad_unidades' => 0]);
        $reserva->cantidad_unidades = round((float) $reserva->cantidad_unidades + $toma, 3);
        $reserva->save();
    }

    private function exigirTransaccion(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Las reservas de stock deben hacerse dentro de una transacción.');
        }
    }
}
