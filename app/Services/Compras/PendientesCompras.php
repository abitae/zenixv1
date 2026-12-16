<?php

namespace App\Services\Compras;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Inventario\Recepcion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pendientes accionables del módulo de compras (bandeja del dashboard y contadores del sidebar).
 */
class PendientesCompras
{
    /** Días para considerar que una factura está por vencer (igual que Cuentas por pagar). */
    public const DIAS_POR_VENCER = 7;

    /** Contadores ligeros para el sidebar. @return array<string, int> */
    public function contadores(): array
    {
        return [
            'ordenes_entrega_vencida' => $this->ordenesEntregaVencida()->count(),
            'cuentas_vencidas' => $this->cuentasVencidas()->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function bandeja(): array
    {
        $hoy = now()->toDateString();

        return [
            'requerimientos_vencidos' => SolicitudCotizacion::query()
                ->where('estado', CotizacionService::ENVIADA)
                ->whereDate('fecha_limite', '<', $hoy)
                ->count(),
            'requerimientos_por_adjudicar' => SolicitudCotizacion::query()
                ->where('estado', CotizacionService::EN_EVALUACION)
                ->has('cotizaciones')
                ->count(),
            'requerimientos_sin_orden' => SolicitudCotizacion::query()
                ->where('estado', CotizacionService::ADJUDICADA)
                ->whereDoesntHave('ordenesCompra', fn (Builder $q) => $q->where('estado', '!=', 'ANULADA'))
                ->count(),
            'ordenes_por_recibir' => OrdenCompra::query()->whereIn('estado', CompraService::ORDENES_PENDIENTES)->count(),
            'recepciones_por_facturar' => Recepcion::query()->where('estado', 'REGISTRADA')->where('estado_facturacion', '!=', 'FACTURADA')->count(),
            'ordenes_entrega_vencida' => $this->ordenesEntregaVencida()->count(),
            'cuentas_vencidas' => $this->montosPorMoneda($this->cuentasVencidas()),
            'cuentas_por_vencer' => $this->montosPorMoneda($this->deuda()
                ->whereDate('fecha_vencimiento_pago', '>=', $hoy)
                ->whereDate('fecha_vencimiento_pago', '<=', now()->addDays(self::DIAS_POR_VENCER)->toDateString())),
            'dias_por_vencer' => self::DIAS_POR_VENCER,
        ];
    }

    private function ordenesEntregaVencida(): Builder
    {
        return OrdenCompra::query()
            ->whereIn('estado', CompraService::ORDENES_PENDIENTES)
            ->whereDate('fecha_entrega', '<', now()->toDateString());
    }

    /** Comprobantes vigentes con saldo (mismos tipos que Cuentas por pagar). */
    private function deuda(): Builder
    {
        return Compra::query()
            ->where('compras.estado', '!=', 'ANULADA')
            ->whereIn('tipo_comprobante', ['FACTURA', 'BOLETA', 'NOTA_VENTA', 'OTRO', 'NOTA_DEBITO'])
            ->where('estado_pago', '!=', 'PAGADO')
            ->where('saldo', '>', 0);
    }

    private function cuentasVencidas(): Builder
    {
        return $this->deuda()->whereDate('fecha_vencimiento_pago', '<', now()->toDateString());
    }

    /** @return array{documentos: int, montos: list<array{codigo: string, simbolo: string, saldo: float}>} */
    private function montosPorMoneda(Builder $query): array
    {
        $filas = $query->join('monedas', 'monedas.id', '=', 'compras.moneda_id')
            ->groupBy('monedas.id', 'monedas.codigo', 'monedas.simbolo')
            ->orderBy('monedas.id')
            ->selectRaw('monedas.codigo, monedas.simbolo, count(*) as documentos, sum(compras.saldo) as saldo')
            ->get();

        return [
            'documentos' => (int) $filas->sum('documentos'),
            'montos' => $filas->map(fn ($f) => ['codigo' => $f->codigo, 'simbolo' => $f->simbolo, 'saldo' => (float) $f->saldo])->values()->all(),
        ];
    }
}
