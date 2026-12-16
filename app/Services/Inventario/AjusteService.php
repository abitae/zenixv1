<?php

namespace App\Services\Inventario;

use App\Models\Inventario\AjusteInventario;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\User;
use App\Services\Numerador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajustes de inventario: se registran en BORRADOR y solo mueven stock al aprobarlos (otra persona).
 * - Salidas (merma, vencido, rotura, muestra médica): retiran unidades de lotes del almacén.
 * - Inventario inicial: ingresa lotes (nuevos o existentes) con su costo.
 * - Inventario físico: la diferencia entre lo contado y el sistema se ajusta en cada lote.
 * - Otro: entrada o salida en lotes del almacén.
 */
class AjusteService
{
    public const MOTIVOS = ['INVENTARIO_INICIAL', 'INVENTARIO_FISICO', 'MERMA', 'VENCIDO', 'ROTURA', 'MUESTRA_MEDICA', 'OTRO'];

    /** Motivos que solo retiran mercadería. */
    public const SALIDAS = ['MERMA', 'VENCIDO', 'ROTURA', 'MUESTRA_MEDICA'];

    public function __construct(
        private Numerador $numerador,
        private MovimientoInventario $inventario,
        private RegistroLotes $lotes,
    ) {}

    /**
     * Cada línea trae lote_id (o producto_id + numero_lote + fecha_vencimiento para un lote nuevo del inventario inicial)
     * y diferencia con signo (o cantidad_fisica en el inventario físico); costo_unitario es opcional en las entradas.
     *
     * @param  array{almacen_id: int, motivo: string, observacion?: ?string, items: list<array<string, mixed>>}  $datos
     */
    public function crear(array $datos, User $usuario): AjusteInventario
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $almacenId = (int) $datos['almacen_id'];
            $motivo = $datos['motivo'];
            [$serie, $numero] = $this->numerador->siguiente('AJUSTE', $almacenId);

            $ajuste = AjusteInventario::create([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'fecha' => now(),
                'almacen_id' => $almacenId,
                'motivo' => $motivo,
                'estado' => 'BORRADOR',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $lotesVistos = [];
            foreach (array_values($datos['items']) as $i => $item) {
                $lote = ! empty($item['lote_id'])
                    ? Lote::query()->find($item['lote_id'])
                    : ($motivo === 'INVENTARIO_INICIAL' && ! empty($item['numero_lote'])
                        ? $this->lotes->obtener((int) $item['producto_id'], (string) $item['numero_lote'], (string) $item['fecha_vencimiento'], null, "items.{$i}.fecha_vencimiento")
                        : null);
                if (! $lote) {
                    throw ValidationException::withMessages(["items.{$i}.lote_id" => 'Elija el lote.']);
                }
                if (isset($lotesVistos[$lote->id])) {
                    throw ValidationException::withMessages(["items.{$i}.lote_id" => "El lote {$lote->numero_lote} está repetido."]);
                }
                $lotesVistos[$lote->id] = true;

                $stock = StockLote::query()->where('almacen_id', $almacenId)->where('lote_id', $lote->id)->first();
                $sistema = (float) ($stock?->cantidad ?? 0);
                $diferencia = $motivo === 'INVENTARIO_FISICO'
                    ? round((float) $item['cantidad_fisica'] - $sistema, 3)
                    : round((float) ($item['diferencia'] ?? 0), 3);

                $this->validarDiferencia($motivo, $diferencia, $sistema, $lote, $i);

                $costo = $diferencia > 0 && isset($item['costo_unitario']) && $item['costo_unitario'] !== ''
                    ? (float) $item['costo_unitario']
                    : $this->costoActual($almacenId, $lote, $stock);

                $ajuste->detalles()->create([
                    'producto_id' => $lote->producto_id,
                    'lote_id' => $lote->id,
                    'cantidad_sistema' => $sistema,
                    'cantidad_fisica' => round($sistema + $diferencia, 3),
                    'diferencia' => $diferencia,
                    'costo_unitario' => round($costo, 6),
                ]);
            }

            return $ajuste;
        });
    }

    /** Aprueba el ajuste: aplica cada diferencia al stock del almacén. Debe aprobarlo alguien distinto de quien lo registró. */
    public function aprobar(AjusteInventario $ajuste, User $usuario): void
    {
        DB::transaction(function () use ($ajuste, $usuario) {
            $ajuste = AjusteInventario::query()->lockForUpdate()->findOrFail($ajuste->id);
            if ($ajuste->estado !== 'BORRADOR') {
                throw ValidationException::withMessages(['estado' => 'El ajuste ya no está pendiente de aprobación.']);
            }
            if ($ajuste->user_id === $usuario->id) {
                throw ValidationException::withMessages(['estado' => 'El ajuste debe aprobarlo una persona distinta de quien lo registró.']);
            }

            foreach ($ajuste->detalles()->with('lote')->get() as $d) {
                $diferencia = (float) $d->diferencia;
                if (abs($diferencia) < 0.0005) {
                    continue;
                }
                $observacion = 'Ajuste: '.mb_strtolower(str_replace('_', ' ', $ajuste->motivo));
                $diferencia > 0
                    ? $this->inventario->entrada($ajuste->almacen_id, $d->lote, 'AJUSTE_ENTRADA', $ajuste, $ajuste->numero, $diferencia, (float) $d->costo_unitario, $usuario->id, $observacion)
                    : $this->inventario->salida($ajuste->almacen_id, $d->lote, 'AJUSTE_SALIDA', $ajuste, $ajuste->numero, -$diferencia, (float) $d->costo_unitario, $usuario->id, $observacion);
            }

            $ajuste->update(['estado' => 'APROBADO', 'aprobado_por' => $usuario->id]);
        });
    }

    /** Anula un ajuste en borrador (los aprobados se corrigen con otro ajuste). */
    public function anular(AjusteInventario $ajuste, ?string $motivo = null): void
    {
        DB::transaction(function () use ($ajuste, $motivo) {
            $ajuste = AjusteInventario::query()->lockForUpdate()->findOrFail($ajuste->id);
            if ($ajuste->estado !== 'BORRADOR') {
                throw ValidationException::withMessages(['estado' => 'Solo se anula un ajuste en borrador; un ajuste aprobado se corrige con otro ajuste.']);
            }
            $ajuste->update([
                'estado' => 'ANULADO',
                'observacion' => trim(($ajuste->observacion ? $ajuste->observacion.' · ' : '').'Anulado'.($motivo ? ": {$motivo}" : '')),
            ]);
        });
    }

    private function validarDiferencia(string $motivo, float $diferencia, float $sistema, Lote $lote, int $i): void
    {
        $campo = $motivo === 'INVENTARIO_FISICO' ? "items.{$i}.cantidad_fisica" : "items.{$i}.diferencia";

        if (in_array($motivo, self::SALIDAS, true) && $diferencia >= 0) {
            throw ValidationException::withMessages([$campo => 'Indique cuántas unidades se retiran.']);
        }
        if ($motivo === 'INVENTARIO_INICIAL' && $diferencia <= 0) {
            throw ValidationException::withMessages([$campo => 'Indique cuántas unidades ingresan.']);
        }
        if ($motivo === 'OTRO' && abs($diferencia) < 0.0005) {
            throw ValidationException::withMessages([$campo => 'La cantidad no puede ser cero.']);
        }
        if ($motivo === 'INVENTARIO_FISICO' && $sistema + $diferencia < 0) {
            throw ValidationException::withMessages([$campo => 'La cantidad contada no puede ser negativa.']);
        }
        if ($diferencia < 0 && -$diferencia > $sistema + 0.0005) {
            throw ValidationException::withMessages([$campo => "Del lote {$lote->numero_lote} solo hay {$sistema} unidades en el almacén."]);
        }
    }

    /** Costo del lote en el almacén o, si no tiene, el promedio del producto (último kardex). */
    private function costoActual(int $almacenId, Lote $lote, ?StockLote $stock): float
    {
        if ($stock && (float) $stock->costo_unitario > 0) {
            return (float) $stock->costo_unitario;
        }

        return (float) Kardex::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $lote->producto_id)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->value('costo_promedio');
    }
}
