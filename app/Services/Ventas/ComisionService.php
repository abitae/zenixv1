<?php

namespace App\Services\Ventas;

use App\Models\Comisiones\Comision;
use App\Models\Comisiones\LiquidacionComision;
use App\Models\Comisiones\ReglaComision;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\CobroAplicacion;
use App\Models\User;
use App\Models\Ventas\Venta;
use App\Models\Ventas\VentaDetalle;
use App\Services\Numerador;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Comisiones de vendedores en moneda base. Base según vendedores.base_comision:
 * VENTA_NETA (valor de venta sin IGV) y UTILIDAD (valor de venta − costo) al emitir; COBRADO al aplicar cobros.
 * El porcentaje sale de la regla vigente más específica (producto > laboratorio > categoría > general; luego
 * vendedor propio y prioridad) o, sin regla, del porcentaje del vendedor.
 * Las anulaciones dejan sin efecto lo pendiente y generan ajustes negativos de lo ya liquidado.
 */
class ComisionService
{
    public const PENDIENTE = 'PENDIENTE';

    public const LIQUIDADA = 'LIQUIDADA';

    public const ANULADA = 'ANULADA';

    public function __construct(private Numerador $numerador) {}

    /** Comisiones al emitir un comprobante (o negativas, si es nota de crédito). */
    public function alEmitir(Venta $venta): void
    {
        $vendedor = $venta->vendedor_id ? Vendedor::withTrashed()->find($venta->vendedor_id) : null;
        if (! $vendedor || $vendedor->base_comision === 'COBRADO') {
            return;
        }
        $signo = $venta->tipo_comprobante === 'NOTA_CREDITO' ? -1 : 1;
        $tc = (float) $venta->tipo_cambio ?: 1.0;
        $fecha = $venta->fecha_emision->toDateString();

        foreach ($venta->detalles()->with('producto:id,categoria_id,laboratorio_id')->get() as $detalle) {
            $valor = (float) $detalle->subtotal * $tc;
            $base = $vendedor->base_comision === 'UTILIDAD'
                ? $valor - (float) $detalle->costo_unitario * (float) $detalle->cantidad_unidades
                : $valor;
            $this->registrar($vendedor, $venta, $detalle, null, $signo * $base, $fecha);
        }
    }

    /** Comisión de un cobro aplicado para vendedores con base COBRADO (proporcional a cada línea, sin IGV). */
    public function alCobrar(CobroAplicacion $aplicacion): void
    {
        $venta = $aplicacion->venta;
        $vendedor = $venta?->vendedor_id ? Vendedor::withTrashed()->find($venta->vendedor_id) : null;
        if (! $vendedor || $vendedor->base_comision !== 'COBRADO' || (float) $venta->total <= 0) {
            return;
        }
        $proporcion = (float) $aplicacion->monto / (float) $venta->total;
        $tc = (float) $aplicacion->cobro->tipo_cambio ?: 1.0;
        $fecha = $aplicacion->cobro->fecha->toDateString();

        foreach ($venta->detalles()->with('producto:id,categoria_id,laboratorio_id')->get() as $detalle) {
            $this->registrar($vendedor, $venta, $detalle, $aplicacion, (float) $detalle->subtotal * $proporcion * $tc, $fecha);
        }
    }

    /** Deja sin efecto las comisiones de un comprobante anulado. */
    public function anularDeVenta(Venta $venta): void
    {
        $this->revertir(Comision::query()->where('venta_id', $venta->id)->whereNull('cobro_aplicacion_id'));
    }

    /** Deja sin efecto las comisiones de las aplicaciones de un cobro anulado. */
    public function anularDeAplicaciones(Collection $aplicacionIds): void
    {
        $this->revertir(Comision::query()->whereIn('cobro_aplicacion_id', $aplicacionIds));
    }

    /**
     * Pendientes sin liquidación → ANULADA; las ya liquidadas (o incluidas en una liquidación en curso) se compensan
     * con un ajuste de signo contrario que entra en la próxima liquidación. Cada documento se anula una sola vez.
     */
    private function revertir($query): void
    {
        foreach ($query->whereIn('estado', [self::PENDIENTE, self::LIQUIDADA])->orderBy('id')->lockForUpdate()->get() as $c) {
            if ($c->estado === self::PENDIENTE && ! $c->liquidacion_id) {
                $c->update(['estado' => self::ANULADA]);

                continue;
            }
            Comision::create([
                ...$c->only(['vendedor_id', 'venta_id', 'venta_detalle_id', 'cobro_aplicacion_id', 'regla_comision_id', 'porcentaje']),
                'base_calculo' => -(float) $c->base_calculo,
                'monto' => -(float) $c->monto,
                'estado' => self::PENDIENTE,
            ]);
        }
    }

    private function registrar(Vendedor $vendedor, Venta $venta, VentaDetalle $detalle, ?CobroAplicacion $aplicacion, float $base, string $fecha): void
    {
        [$regla, $porcentaje] = $this->porcentaje($vendedor, $detalle, $fecha);
        $monto = round($base * $porcentaje / 100, 2);
        if (abs($monto) < 0.01) {
            return;
        }
        Comision::create([
            'vendedor_id' => $vendedor->id,
            'venta_id' => $venta->id,
            'venta_detalle_id' => $detalle->id,
            'cobro_aplicacion_id' => $aplicacion?->id,
            'regla_comision_id' => $regla?->id,
            'base_calculo' => round($base, 2),
            'porcentaje' => $porcentaje,
            'monto' => $monto,
            'estado' => self::PENDIENTE,
        ]);
    }

    /** @return array{0: ?ReglaComision, 1: float} */
    public function porcentaje(Vendedor $vendedor, VentaDetalle $detalle, string $fecha): array
    {
        $producto = $detalle->producto;
        $regla = ReglaComision::query()->vigentes($fecha)
            ->where(fn ($q) => $q->whereNull('vendedor_id')->orWhere('vendedor_id', $vendedor->id))
            ->where(fn ($q) => $q->whereNull('producto_id')->orWhere('producto_id', $detalle->producto_id))
            ->where(fn ($q) => $q->whereNull('laboratorio_id')->orWhere('laboratorio_id', $producto?->laboratorio_id))
            ->where(fn ($q) => $q->whereNull('categoria_id')->orWhere('categoria_id', $producto?->categoria_id))
            ->get()
            ->sortByDesc(fn (ReglaComision $r) => sprintf('%d%d%d%d%05d%010d',
                $r->producto_id ? 1 : 0, $r->laboratorio_id ? 1 : 0, $r->categoria_id ? 1 : 0, $r->vendedor_id ? 1 : 0, $r->prioridad, $r->id))
            ->first();

        return [$regla, (float) ($regla?->porcentaje ?? $vendedor->comision_porcentaje)];
    }

    /* ---------------------------------------------------------------- Liquidaciones */

    /** Agrupa las comisiones pendientes del vendedor generadas en el periodo. */
    public function liquidar(int $vendedorId, string $desde, string $hasta, User $usuario): LiquidacionComision
    {
        return DB::transaction(function () use ($vendedorId, $desde, $hasta, $usuario) {
            $comisiones = Comision::query()
                ->where('vendedor_id', $vendedorId)
                ->where('estado', self::PENDIENTE)
                ->whereNull('liquidacion_id')
                ->whereDate('created_at', '>=', $desde)
                ->whereDate('created_at', '<=', $hasta)
                ->lockForUpdate()
                ->get();
            if ($comisiones->isEmpty()) {
                throw ValidationException::withMessages(['vendedor_id' => 'El vendedor no tiene comisiones pendientes en el periodo.']);
            }

            [$serie, $numero] = $this->numerador->siguiente('LIQUIDACION_COMISION');
            $total = round((float) $comisiones->sum('monto'), 2);
            $liquidacion = LiquidacionComision::create([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'vendedor_id' => $vendedorId,
                'periodo_desde' => $desde,
                'periodo_hasta' => $hasta,
                'total_ventas' => round((float) $comisiones->sum('base_calculo'), 2),
                'total_comision' => $total,
                'ajustes' => 0,
                'total_pagar' => $total,
                'estado' => 'BORRADOR',
                'user_id' => $usuario->id,
            ]);
            Comision::query()->whereKey($comisiones->modelKeys())->update(['liquidacion_id' => $liquidacion->id]);

            return $liquidacion;
        });
    }

    public function ajustar(LiquidacionComision $liquidacion, float $ajustes): void
    {
        DB::transaction(function () use ($liquidacion, $ajustes) {
            $liquidacion = $this->bloquearLiquidacion($liquidacion, ['BORRADOR'], 'ajustar');
            $liquidacion->update(['ajustes' => round($ajustes, 2), 'total_pagar' => round((float) $liquidacion->total_comision + $ajustes, 2)]);
        });
    }

    public function aprobar(LiquidacionComision $liquidacion): void
    {
        DB::transaction(function () use ($liquidacion) {
            $liquidacion = $this->bloquearLiquidacion($liquidacion, ['BORRADOR'], 'aprobar');
            $liquidacion->comisiones()->where('estado', self::PENDIENTE)->update(['estado' => self::LIQUIDADA]);
            $liquidacion->update(['estado' => 'APROBADA']);
        });
    }

    public function pagar(LiquidacionComision $liquidacion, string $fecha): void
    {
        DB::transaction(function () use ($liquidacion, $fecha) {
            $liquidacion = $this->bloquearLiquidacion($liquidacion, ['APROBADA'], 'pagar');
            $liquidacion->update(['estado' => 'PAGADA', 'fecha_pago' => $fecha]);
        });
    }

    /** Elimina una liquidación en borrador y devuelve sus comisiones a pendientes. */
    public function descartar(LiquidacionComision $liquidacion): void
    {
        DB::transaction(function () use ($liquidacion) {
            $liquidacion = $this->bloquearLiquidacion($liquidacion, ['BORRADOR'], 'descartar');
            $liquidacion->comisiones()->update(['liquidacion_id' => null]);
            $liquidacion->delete();
        });
    }

    private function bloquearLiquidacion(LiquidacionComision $liquidacion, array $estados, string $accion): LiquidacionComision
    {
        $liquidacion = LiquidacionComision::query()->lockForUpdate()->findOrFail($liquidacion->id);
        if (! in_array($liquidacion->estado, $estados, true)) {
            throw ValidationException::withMessages(['estado' => "No se puede {$accion} una liquidación en estado ".mb_strtolower($liquidacion->estado).'.']);
        }

        return $liquidacion;
    }
}
