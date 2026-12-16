<?php

namespace App\Services\Ventas;

use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\Venta;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pendientes accionables del módulo de ventas (bandeja del dashboard y contadores del sidebar).
 */
class PendientesVentas
{
    /** Días para considerar que un comprobante está por vencer (igual que Cuentas por cobrar). */
    public const DIAS_POR_VENCER = 7;

    /** Contadores ligeros para el sidebar. @return array<string, int> */
    public function contadores(): array
    {
        return [
            'pedidos_por_facturar' => $this->pedidosPorFacturar()->count(),
            'cobros_vencidos' => $this->vencidas()->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function bandeja(): array
    {
        $hoy = now()->toDateString();

        return [
            'cotizaciones_por_responder' => PedidoVenta::query()->cotizaciones()
                ->where('estado', CotizacionVentaService::ENVIADA)
                ->whereDate('valido_hasta', '>=', $hoy)
                ->count(),
            'cotizaciones_por_convertir' => PedidoVenta::query()->cotizaciones()
                ->where('estado', CotizacionVentaService::ACEPTADA)
                ->count(),
            'pedidos_por_aprobar' => PedidoVenta::query()->pedidos()->where('estado', PedidoVentaService::BORRADOR)->count(),
            'pedidos_por_facturar' => $this->pedidosPorFacturar()->count(),
            'cobros_vencidos' => $this->montosPorMoneda($this->vencidas()),
            'cobros_por_vencer' => $this->montosPorMoneda($this->porCobrar()
                ->whereDate('fecha_vencimiento', '>=', $hoy)
                ->whereDate('fecha_vencimiento', '<=', now()->addDays(self::DIAS_POR_VENCER)->toDateString())),
            'dias_por_vencer' => self::DIAS_POR_VENCER,
        ];
    }

    private function pedidosPorFacturar(): Builder
    {
        return PedidoVenta::query()->pedidos()->whereIn('estado', PedidoVentaService::FACTURABLES);
    }

    /** Comprobantes vigentes con saldo (los mismos de Cuentas por cobrar). */
    private function porCobrar(): Builder
    {
        return Venta::query()->comprobantes()->where('ventas.estado', 'EMITIDA')->where('saldo', '>', 0);
    }

    private function vencidas(): Builder
    {
        return $this->porCobrar()->whereDate('fecha_vencimiento', '<', now()->toDateString());
    }

    /** @return array{documentos: int, montos: list<array{codigo: string, simbolo: string, saldo: float}>} */
    private function montosPorMoneda(Builder $query): array
    {
        $filas = $query->join('monedas', 'monedas.id', '=', 'ventas.moneda_id')
            ->groupBy('monedas.id', 'monedas.codigo', 'monedas.simbolo')
            ->orderBy('monedas.id')
            ->selectRaw('monedas.codigo, monedas.simbolo, count(*) as documentos, sum(ventas.saldo) as saldo')
            ->toBase()
            ->get();

        return [
            'documentos' => (int) $filas->sum('documentos'),
            'montos' => $filas->map(fn ($f) => ['codigo' => $f->codigo, 'simbolo' => $f->simbolo, 'saldo' => (float) $f->saldo])->values()->all(),
        ];
    }
}
