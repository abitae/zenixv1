<?php

namespace App\Services\Inventario;

use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\Inventario\Transferencia;
use App\Models\Inventario\TransferenciaDetalle;
use App\Models\User;
use App\Services\Numerador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transferencias entre almacenes: BORRADOR → EN_TRANSITO (sale del origen) → RECIBIDA (entra al destino).
 * Solo se transfieren lotes liberados y no vencidos, con stock disponible (no reservado) en el origen.
 * Si llega menos de lo enviado, el faltante queda registrado en la línea (salió del origen y no entró al destino).
 */
class TransferenciaService
{
    public function __construct(private Numerador $numerador, private MovimientoInventario $inventario) {}

    /**
     * @param  array{almacen_origen_id: int, almacen_destino_id: int, observacion?: ?string, items: list<array{lote_id: int, cantidad: float|string}>}  $datos
     */
    public function crear(array $datos, User $usuario): Transferencia
    {
        return DB::transaction(function () use ($datos, $usuario) {
            [$serie, $numero] = $this->numerador->siguiente('TRANSFERENCIA', (int) $datos['almacen_origen_id']);

            $transferencia = Transferencia::create([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'fecha' => now(),
                'almacen_origen_id' => $datos['almacen_origen_id'],
                'almacen_destino_id' => $datos['almacen_destino_id'],
                'estado' => 'BORRADOR',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);
            $this->guardarLineas($transferencia, $datos['items']);

            return $transferencia;
        });
    }

    /** Cambia almacenes y líneas de un borrador. */
    public function actualizar(Transferencia $transferencia, array $datos): Transferencia
    {
        return DB::transaction(function () use ($transferencia, $datos) {
            $transferencia = Transferencia::query()->lockForUpdate()->findOrFail($transferencia->id);
            $this->exigirEstado($transferencia, 'BORRADOR', 'Solo se puede editar una transferencia en borrador.');

            $transferencia->update([
                'almacen_origen_id' => $datos['almacen_origen_id'],
                'almacen_destino_id' => $datos['almacen_destino_id'],
                'observacion' => $datos['observacion'] ?? null,
            ]);
            $transferencia->detalles()->delete();
            $this->guardarLineas($transferencia, $datos['items']);

            return $transferencia;
        });
    }

    /** Despacha: la mercadería sale del almacén de origen y queda en tránsito. */
    public function despachar(Transferencia $transferencia, User $usuario): void
    {
        DB::transaction(function () use ($transferencia, $usuario) {
            $transferencia = Transferencia::query()->lockForUpdate()->findOrFail($transferencia->id);
            $this->exigirEstado($transferencia, 'BORRADOR', 'La transferencia ya fue despachada.');

            $detalles = $transferencia->detalles()->with('lote')->get();
            foreach ($detalles as $i => $d) {
                $this->validarLote($d->lote, $transferencia->almacen_origen_id, (float) $d->cantidad, $i);
                $costo = (float) StockLote::query()->where('almacen_id', $transferencia->almacen_origen_id)->where('lote_id', $d->lote_id)->value('costo_unitario');
                $this->inventario->salida($transferencia->almacen_origen_id, $d->lote, 'TRANSF_SALIDA', $transferencia, $transferencia->numero,
                    (float) $d->cantidad, $costo, $usuario->id, 'Envío a '.$transferencia->almacenDestino?->nombre);
            }

            $transferencia->update(['estado' => 'EN_TRANSITO', 'fecha' => now()]);
        });
    }

    /**
     * Recibe en el destino lo que llegó de cada línea (por defecto, todo lo enviado).
     *
     * @param  array<int, float|string>  $recibido  id de la línea => cantidad recibida
     */
    public function recibir(Transferencia $transferencia, array $recibido, User $usuario, ?string $observacion = null): void
    {
        DB::transaction(function () use ($transferencia, $recibido, $usuario, $observacion) {
            $transferencia = Transferencia::query()->lockForUpdate()->findOrFail($transferencia->id);
            $this->exigirEstado($transferencia, 'EN_TRANSITO', 'La transferencia no está en tránsito.');

            foreach ($transferencia->detalles()->with('lote')->get() as $i => $d) {
                $cantidad = round((float) ($recibido[$d->id] ?? $d->cantidad), 3);
                if ($cantidad < 0 || $cantidad > (float) $d->cantidad + 0.0005) {
                    throw ValidationException::withMessages(["recibido.{$d->id}" => 'La cantidad recibida debe estar entre 0 y lo enviado ('.(float) $d->cantidad.').']);
                }
                if ($cantidad > 0) {
                    $costo = $this->costoDeSalida($transferencia, $d->lote_id);
                    $this->inventario->entrada($transferencia->almacen_destino_id, $d->lote, 'TRANSF_ENTRADA', $transferencia, $transferencia->numero,
                        $cantidad, $costo, $usuario->id, 'Recibido de '.$transferencia->almacenOrigen?->nombre);
                }
                $d->update(['cantidad_recibida' => $cantidad]);
            }

            $transferencia->update([
                'estado' => 'RECIBIDA',
                'recibido_por' => $usuario->id,
                'recibido_at' => now(),
                'observacion' => $observacion
                    ? trim(($transferencia->observacion ? $transferencia->observacion.' · ' : '').'Recepción: '.$observacion)
                    : $transferencia->observacion,
            ]);
        });
    }

    /** Anula un borrador, o una transferencia en tránsito devolviendo la mercadería al origen. */
    public function anular(Transferencia $transferencia, User $usuario, ?string $motivo = null): void
    {
        DB::transaction(function () use ($transferencia, $usuario, $motivo) {
            $transferencia = Transferencia::query()->lockForUpdate()->findOrFail($transferencia->id);
            if (! in_array($transferencia->estado, ['BORRADOR', 'EN_TRANSITO'], true)) {
                throw ValidationException::withMessages(['estado' => 'Solo se anula una transferencia en borrador o en tránsito.']);
            }

            if ($transferencia->estado === 'EN_TRANSITO') {
                foreach ($transferencia->detalles()->with('lote')->get() as $d) {
                    $costo = $this->costoDeSalida($transferencia, $d->lote_id);
                    $this->inventario->entrada($transferencia->almacen_origen_id, $d->lote, 'ANULACION', $transferencia, $transferencia->numero,
                        (float) $d->cantidad, $costo, $usuario->id, 'Anulación de transferencia');
                }
            }

            $transferencia->update([
                'estado' => 'ANULADA',
                'observacion' => trim(($transferencia->observacion ? $transferencia->observacion.' · ' : '').'Anulada'.($motivo ? ": {$motivo}" : '')),
            ]);
        });
    }

    /**
     * Regla de disponibilidad: lote liberado, no vencido y con stock libre suficiente en el almacén.
     */
    public function validarLote(?Lote $lote, int $almacenId, float $cantidad, int $indice): void
    {
        $campo = "items.{$indice}.cantidad";
        if (! $lote) {
            throw ValidationException::withMessages([$campo => 'El lote no existe.']);
        }
        if ($lote->estado !== 'LIBERADO') {
            throw ValidationException::withMessages([$campo => "El lote {$lote->numero_lote} está ".mb_strtolower($lote->estado).' y no se puede transferir.']);
        }
        if ($lote->fecha_vencimiento->lt(today())) {
            throw ValidationException::withMessages([$campo => "El lote {$lote->numero_lote} está vencido."]);
        }

        $stock = StockLote::query()->where('almacen_id', $almacenId)->where('lote_id', $lote->id)->first();
        $disponible = $stock ? (float) $stock->cantidad - (float) $stock->cantidad_reservada : 0.0;
        if ($cantidad > $disponible + 0.0005) {
            throw ValidationException::withMessages([$campo => "Del lote {$lote->numero_lote} solo hay {$disponible} unidades disponibles."]);
        }
    }

    /** @param  list<array{lote_id: int, cantidad: float|string}>  $items */
    private function guardarLineas(Transferencia $transferencia, array $items): void
    {
        if ((int) $transferencia->almacen_origen_id === (int) $transferencia->almacen_destino_id) {
            throw ValidationException::withMessages(['almacen_destino_id' => 'El almacén de destino debe ser distinto del de origen.']);
        }

        $lotes = Lote::query()->whereIn('id', collect($items)->pluck('lote_id'))->get()->keyBy('id');
        foreach (array_values($items) as $i => $item) {
            $lote = $lotes->get((int) $item['lote_id']);
            $this->validarLote($lote, (int) $transferencia->almacen_origen_id, (float) $item['cantidad'], $i);

            TransferenciaDetalle::create([
                'transferencia_id' => $transferencia->id,
                'producto_id' => $lote->producto_id,
                'lote_id' => $lote->id,
                'cantidad' => round((float) $item['cantidad'], 3),
            ]);
        }
    }

    /** Costo al que salió el lote del origen: con él entra al destino (o vuelve al origen si se anula). */
    private function costoDeSalida(Transferencia $transferencia, int $loteId): float
    {
        return (float) Kardex::query()
            ->where('documento_type', $transferencia->getMorphClass())
            ->where('documento_id', $transferencia->id)
            ->where('lote_id', $loteId)
            ->where('tipo_movimiento', 'TRANSF_SALIDA')
            ->orderByDesc('id')
            ->value('costo_unitario');
    }

    private function exigirEstado(Transferencia $transferencia, string $estado, string $mensaje): void
    {
        if ($transferencia->estado !== $estado) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }
    }
}
