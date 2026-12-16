<?php

namespace App\Services\Ventas;

use App\Models\Tesoreria\Cobro;
use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\Venta;
use Illuminate\Support\Collection;

/**
 * Cadena documental de una venta: cotización → pedido(s) → comprobantes → notas de crédito y cobros.
 */
class TrazabilidadVentas
{
    public function desdeDocumento(PedidoVenta $documento): array
    {
        if ($documento->tipo === PedidoVenta::COTIZACION) {
            return $this->armar($documento, $documento->derivados()->orderBy('id')->get());
        }

        return $this->armar($documento->origen, collect([$documento]));
    }

    public function desdeVenta(Venta $venta): array
    {
        if ($venta->tipo_comprobante === 'NOTA_CREDITO' && $venta->referencia) {
            $venta = $venta->referencia;
        }
        $pedido = $venta->pedido;
        if ($pedido) {
            return $this->armar($pedido->origen, collect([$pedido]));
        }

        return $this->armar(null, collect(), collect([$venta]));
    }

    private function armar(?PedidoVenta $cotizacion, Collection $pedidos, ?Collection $comprobantes = null): array
    {
        $comprobantes ??= Venta::query()->comprobantes()->whereIn('pedido_id', $pedidos->pluck('id'))->orderBy('id')->get();
        $ids = $comprobantes->pluck('id')->all();
        $notas = Venta::query()->where('tipo_comprobante', 'NOTA_CREDITO')->whereIn('venta_referencia_id', $ids)->orderBy('id')->get();
        $cobros = Cobro::query()->whereHas('aplicaciones', fn ($q) => $q->whereIn('venta_id', $ids))->orderBy('id')->get(['id', 'numero', 'estado']);
        $doc = fn (PedidoVenta $d) => ['id' => $d->id, 'numero' => $d->numero, 'estado' => $d->estado];
        $venta = fn (Venta $v) => ['id' => $v->id, 'numero' => $v->numero_completo, 'tipo' => $v->tipo_comprobante, 'estado' => $v->estado, 'estado_pago' => $v->estado_pago];

        return [
            'cotizacion' => $cotizacion ? $doc($cotizacion) : null,
            'pedidos' => $pedidos->map($doc)->values()->all(),
            'comprobantes' => $comprobantes->map($venta)->values()->all(),
            'notas' => $notas->map($venta)->values()->all(),
            'cobros' => $cobros->map(fn (Cobro $c) => $c->only(['id', 'numero', 'estado']))->values()->all(),
        ];
    }
}
