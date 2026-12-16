<?php

namespace App\Services\Compras;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Inventario\Recepcion;
use App\Models\Tesoreria\Pago;
use Illuminate\Support\Collection;

/**
 * Cadena de documentos de una compra: Requerimiento → Cotizaciones → Órdenes → Recepciones → Comprobantes → Pagos.
 * Se arma desde el documento raíz (el requerimiento si existe) para mostrar el ciclo completo.
 */
class TrazabilidadCompras
{
    /**
     * @return array<string, mixed>
     */
    public function desdeRequerimiento(SolicitudCotizacion $requerimiento): array
    {
        $ordenes = $requerimiento->ordenesCompra()->orderBy('numero')->get(['id', 'numero', 'estado']);

        return [
            'requerimiento' => $requerimiento->only(['id', 'numero', 'estado']),
            'cotizaciones' => [
                'recibidas' => $requerimiento->cotizaciones()->count(),
                'invitados' => $requerimiento->invitaciones()->count(),
            ],
            ...$this->desdeOrdenes($ordenes),
        ];
    }

    /** @return array<string, mixed> */
    public function desdeOrden(OrdenCompra $orden): array
    {
        $requerimiento = $orden->solicitudCotizacion;

        return $requerimiento
            ? $this->desdeRequerimiento($requerimiento)
            : ['requerimiento' => null, 'cotizaciones' => null, ...$this->desdeOrdenes(collect([$orden]))];
    }

    /** @return array<string, mixed> */
    public function desdeCompra(Compra $compra): array
    {
        if ($compra->ordenCompra) {
            return $this->desdeOrden($compra->ordenCompra);
        }

        return [
            'requerimiento' => null,
            'cotizaciones' => null,
            'ordenes' => [],
            'recepciones' => [],
            ...$this->desdeComprobantes(collect([$compra])),
        ];
    }

    /**
     * @param  Collection<int, OrdenCompra>  $ordenes
     * @return array<string, mixed>
     */
    private function desdeOrdenes(Collection $ordenes): array
    {
        $compras = Compra::query()
            ->whereIn('orden_compra_id', $ordenes->pluck('id'))
            ->orderBy('fecha_emision')
            ->get(['id', 'serie', 'numero', 'estado', 'estado_pago']);

        $recepciones = Recepcion::query()
            ->whereIn('orden_compra_id', $ordenes->pluck('id'))
            ->orderBy('fecha')
            ->orderBy('id')
            ->get(['id', 'numero', 'estado', 'estado_facturacion']);

        return [
            'ordenes' => $ordenes->map(fn (OrdenCompra $o) => $o->only(['id', 'numero', 'estado']))->values()->all(),
            'recepciones' => $recepciones->map(fn (Recepcion $r) => $r->only(['id', 'numero', 'estado', 'estado_facturacion']))->values()->all(),
            ...$this->desdeComprobantes($compras),
        ];
    }

    /**
     * @param  Collection<int, Compra>  $compras
     * @return array<string, mixed>
     */
    private function desdeComprobantes(Collection $compras): array
    {
        $pagos = $compras->isEmpty() ? collect() : Pago::query()
            ->whereHas('aplicaciones', fn ($q) => $q->whereIn('compra_id', $compras->pluck('id')))
            ->orderBy('fecha')
            ->get(['id', 'numero', 'estado']);

        return [
            'comprobantes' => $compras->map(fn (Compra $c) => [
                'id' => $c->id,
                'numero' => "{$c->serie}-{$c->numero}",
                'estado' => $c->estado,
                'estado_pago' => $c->estado_pago,
            ])->values()->all(),
            'pagos' => $pagos->map(fn ($p) => $p->only(['id', 'numero', 'estado']))->values()->all(),
        ];
    }
}
