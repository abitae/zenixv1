<?php

namespace App\Services\Tesoreria;

use App\Models\Compras\Compra;
use App\Models\Configuracion\TipoCambio;
use App\Models\Tesoreria\Pago;
use App\Models\User;
use App\Services\Numerador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pagos a proveedores aplicados a comprobantes de compra: a cuenta (parcial) o cancelación del saldo.
 */
class PagoService
{
    public function __construct(private Numerador $numerador) {}

    /**
     * Pago de un solo comprobante: a cuenta o cancelación del saldo.
     *
     * @param  array{fecha: string, metodo_pago_id: int, referencia?: ?string, monto: float|string, observacion?: ?string}  $datos
     */
    public function registrar(Compra $compra, array $datos, User $usuario): Pago
    {
        return $this->registrarVarios([['compra_id' => $compra->id, 'monto' => $datos['monto']]], $datos, $usuario, 'monto');
    }

    /**
     * Un solo pago repartido entre varios comprobantes del mismo proveedor y moneda.
     *
     * @param  list<array{compra_id: int, monto: float|string}>  $aplicaciones
     * @param  array{fecha: string, metodo_pago_id: int, referencia?: ?string, observacion?: ?string}  $datos
     * @param  string|null  $campo  Clave del error de validación para el monto (por defecto, la de cada aplicación)
     */
    public function registrarVarios(array $aplicaciones, array $datos, User $usuario, ?string $campo = null): Pago
    {
        return DB::transaction(function () use ($aplicaciones, $datos, $usuario, $campo) {
            $montos = collect($aplicaciones)
                ->map(fn (array $a, int $i) => ['indice' => $i, 'compra_id' => (int) $a['compra_id'], 'monto' => round((float) $a['monto'], 2)])
                ->filter(fn (array $a) => $a['monto'] > 0)
                ->values();

            if ($montos->isEmpty()) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Indique el monto a pagar en al menos un comprobante.']);
            }
            if ($montos->pluck('compra_id')->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Un comprobante figura más de una vez en el pago.']);
            }

            $compras = Compra::query()->whereIn('id', $montos->pluck('compra_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($compras->count() !== $montos->count()) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Alguno de los comprobantes no existe.']);
            }
            if ($compras->pluck('proveedor_id')->unique()->count() > 1 || $compras->pluck('moneda_id')->unique()->count() > 1) {
                throw ValidationException::withMessages([$campo ?? 'aplicaciones' => 'Solo se pueden pagar juntos comprobantes del mismo proveedor y moneda.']);
            }

            $varios = $montos->count() > 1;
            foreach ($montos as $a) {
                $compra = $compras[$a['compra_id']];
                $clave = $campo ?? "aplicaciones.{$a['indice']}.monto";
                $prefijo = $varios ? "{$compra->numero_completo}: " : '';
                $saldo = (float) $compra->saldo;

                if ($compra->estado === 'ANULADA') {
                    throw ValidationException::withMessages([$clave => $prefijo.'el comprobante está anulado.']);
                }
                if ($saldo <= 0) {
                    throw ValidationException::withMessages([$clave => $prefijo.'el comprobante ya está cancelado.']);
                }
                if ($a['monto'] > $saldo) {
                    throw ValidationException::withMessages([$clave => $prefijo.'el monto supera el saldo pendiente ('.number_format($saldo, 2).').']);
                }
            }

            $primera = $compras->first();
            [$serie, $numero] = $this->numerador->siguiente('PAGO');

            $pago = Pago::create([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'fecha' => $datos['fecha'],
                'proveedor_id' => $primera->proveedor_id,
                'metodo_pago_id' => $datos['metodo_pago_id'],
                'referencia' => $datos['referencia'] ?? null,
                'moneda_id' => $primera->moneda_id,
                'tipo_cambio' => TipoCambio::para($primera->moneda_id, $datos['fecha']),
                'monto' => round($montos->sum('monto'), 2),
                'estado' => 'REGISTRADO',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($montos as $a) {
                $compra = $compras[$a['compra_id']];
                $pago->aplicaciones()->create(['compra_id' => $compra->id, 'monto' => $a['monto']]);

                $nuevoSaldo = round((float) $compra->saldo - $a['monto'], 2);
                $compra->update([
                    'saldo' => $nuevoSaldo,
                    'estado_pago' => $nuevoSaldo <= 0 ? 'PAGADO' : 'PARCIAL',
                ]);
            }

            return $pago;
        });
    }

    /** Anula el pago y devuelve su monto al saldo de los comprobantes a los que se aplicó. */
    public function anular(Pago $pago): void
    {
        DB::transaction(function () use ($pago) {
            $pago = Pago::query()->lockForUpdate()->findOrFail($pago->id);
            if ($pago->estado === 'ANULADO') {
                throw ValidationException::withMessages(['pago' => 'El pago ya está anulado.']);
            }

            foreach ($pago->aplicaciones as $aplicacion) {
                $compra = Compra::query()->lockForUpdate()->find($aplicacion->compra_id);
                if (! $compra || $compra->estado === 'ANULADA') {
                    continue;
                }
                $saldo = min((float) $compra->total, round((float) $compra->saldo + (float) $aplicacion->monto, 2));
                $compra->update([
                    'saldo' => $saldo,
                    'estado_pago' => $saldo <= 0 ? 'PAGADO' : ($saldo < (float) $compra->total ? 'PARCIAL' : 'PENDIENTE'),
                ]);
            }

            $pago->update(['estado' => 'ANULADO']);
        });
    }
}
