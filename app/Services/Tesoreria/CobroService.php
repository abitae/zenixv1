<?php

namespace App\Services\Tesoreria;

use App\Models\Configuracion\TipoCambio;
use App\Models\Tesoreria\Cobro;
use App\Models\User;
use App\Models\Ventas\Venta;
use App\Services\Numerador;
use App\Services\Ventas\ComisionService;
use App\Services\Ventas\VentaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobros a clientes aplicados a comprobantes de venta: a cuenta (parcial), cancelación del saldo o
 * un solo cobro repartido entre varios comprobantes del mismo cliente y moneda. Espejo de PagoService.
 */
class CobroService
{
    public function __construct(private Numerador $numerador, private ComisionService $comisiones) {}

    /**
     * @param  array{fecha: string, metodo_pago_id: int, referencia?: ?string, monto: float|string, observacion?: ?string, vendedor_id?: ?int}  $datos
     */
    public function registrar(Venta $venta, array $datos, User $usuario): Cobro
    {
        return $this->registrarVarios([['venta_id' => $venta->id, 'monto' => $datos['monto']]], $datos, $usuario, 'monto');
    }

    /**
     * @param  list<array{venta_id: int, monto: float|string}>  $aplicaciones
     * @param  string|null  $campo  Clave del error de validación para el monto (por defecto, la de cada aplicación)
     */
    public function registrarVarios(array $aplicaciones, array $datos, User $usuario, ?string $campo = null): Cobro
    {
        return DB::transaction(function () use ($aplicaciones, $datos, $usuario, $campo) {
            $montos = collect($aplicaciones)
                ->map(fn (array $a, int $i) => ['indice' => $i, 'venta_id' => (int) $a['venta_id'], 'monto' => round((float) $a['monto'], 2)])
                ->filter(fn (array $a) => $a['monto'] > 0)
                ->values();

            if ($montos->isEmpty()) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Indique el monto a cobrar en al menos un comprobante.']);
            }
            if ($montos->pluck('venta_id')->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Un comprobante figura más de una vez en el cobro.']);
            }

            $ventas = Venta::query()->whereIn('id', $montos->pluck('venta_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($ventas->count() !== $montos->count()) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Alguno de los comprobantes no existe.']);
            }
            if ($ventas->pluck('cliente_id')->unique()->count() > 1 || $ventas->pluck('moneda_id')->unique()->count() > 1) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Solo se pueden cobrar juntos comprobantes del mismo cliente y moneda.']);
            }

            $varios = $montos->count() > 1;
            foreach ($montos as $a) {
                $venta = $ventas[$a['venta_id']];
                $clave = $campo ?? "aplicaciones.{$a['indice']}.monto";
                $prefijo = $varios ? "{$venta->numero_completo}: " : '';
                $saldo = (float) $venta->saldo;

                if ($venta->estado !== 'EMITIDA') {
                    throw ValidationException::withMessages([$clave => $prefijo.'el comprobante está anulado.']);
                }
                if ($venta->tipo_comprobante === 'NOTA_CREDITO') {
                    throw ValidationException::withMessages([$clave => $prefijo.'las notas de crédito no se cobran.']);
                }
                if ($saldo <= 0) {
                    throw ValidationException::withMessages([$clave => $prefijo.'el comprobante ya está cancelado.']);
                }
                if ($a['monto'] > $saldo + 0.004) {
                    throw ValidationException::withMessages([$clave => $prefijo.'el monto supera el saldo pendiente ('.number_format($saldo, 2).').']);
                }
            }

            $primera = $ventas->first();
            [$serie, $numero] = $this->numerador->siguiente('COBRO', (int) $primera->almacen_id);

            $cobro = Cobro::create([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'fecha' => $datos['fecha'],
                'cliente_id' => $primera->cliente_id,
                'vendedor_id' => $datos['vendedor_id'] ?? $primera->vendedor_id,
                'metodo_pago_id' => $datos['metodo_pago_id'],
                'referencia' => $datos['referencia'] ?? null,
                'moneda_id' => $primera->moneda_id,
                'tipo_cambio' => TipoCambio::para((int) $primera->moneda_id, $datos['fecha']),
                'monto' => round($montos->sum('monto'), 2),
                'estado' => 'REGISTRADO',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($montos as $a) {
                $venta = $ventas[$a['venta_id']];
                $aplicacion = $cobro->aplicaciones()->create(['venta_id' => $venta->id, 'monto' => $a['monto']]);

                $nuevoSaldo = max(0, round((float) $venta->saldo - $a['monto'], 2));
                $venta->update(['saldo' => $nuevoSaldo, 'estado_pago' => VentaService::estadoPago($nuevoSaldo, (float) $venta->total, true)]);
                $this->comisiones->alCobrar($aplicacion->setRelation('venta', $venta)->setRelation('cobro', $cobro));
            }

            return $cobro;
        });
    }

    /** Anula el cobro, devuelve su monto al saldo de los comprobantes y revierte las comisiones por cobranza. */
    public function anular(Cobro $cobro): void
    {
        DB::transaction(function () use ($cobro) {
            $cobro = Cobro::query()->lockForUpdate()->findOrFail($cobro->id);
            if ($cobro->estado === 'ANULADO') {
                throw ValidationException::withMessages(['cobro' => 'El cobro ya está anulado.']);
            }

            foreach ($cobro->aplicaciones as $aplicacion) {
                $venta = Venta::query()->lockForUpdate()->find($aplicacion->venta_id);
                if (! $venta || $venta->estado !== 'EMITIDA') {
                    continue;
                }
                // El saldo no puede superar el total menos lo ya acreditado con notas de crédito
                $acreditado = (float) $venta->notasCredito()->where('estado', 'EMITIDA')->sum(DB::raw('total - saldo'));
                $saldo = min(round((float) $venta->total - $acreditado, 2), round((float) $venta->saldo + (float) $aplicacion->monto, 2));
                $otros = $venta->cobrosAplicados()->where('cobro_id', '!=', $cobro->id)
                    ->whereHas('cobro', fn ($q) => $q->where('estado', '!=', 'ANULADO'))->exists();
                $venta->update(['saldo' => $saldo, 'estado_pago' => VentaService::estadoPago($saldo, (float) $venta->total, $otros)]);
            }
            $this->comisiones->anularDeAplicaciones($cobro->aplicaciones->pluck('id'));

            $cobro->update(['estado' => 'ANULADO']);
        });
    }
}
