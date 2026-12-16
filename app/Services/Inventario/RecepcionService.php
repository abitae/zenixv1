<?php

namespace App\Services\Inventario;

use App\Models\Compras\OrdenCompra;
use App\Models\Compras\OrdenCompraDetalle;
use App\Models\Inventario\Recepcion;
use App\Models\Inventario\RecepcionDetalle;
use App\Models\User;
use App\Services\Compras\CompraService;
use App\Services\Numerador;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recepción de mercadería de una orden de compra (nota de ingreso): el stock entra al almacén por lote,
 * valorizado al precio de la orden, y se actualiza lo recibido de la orden. La factura se registra después.
 */
class RecepcionService
{
    public function __construct(
        private Numerador $numerador,
        private MovimientoInventario $inventario,
        private RegistroLotes $lotes,
    ) {}

    /**
     * @param  array{orden_compra_id: int, almacen_id: int, fecha: string, guia_remision?: ?string, observacion?: ?string,
     *     items: list<array{orden_compra_detalle_id: int, cantidad: float|string, bonificacion?: float|string|null, numero_lote: string, fecha_vencimiento: string}>}  $datos
     */
    public function registrar(array $datos, User $usuario): Recepcion
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $orden = OrdenCompra::query()->lockForUpdate()->findOrFail($datos['orden_compra_id']);
            if (! in_array($orden->estado, CompraService::ORDENES_PENDIENTES, true)) {
                throw ValidationException::withMessages(['orden_compra_id' => "La orden {$orden->numero} no tiene mercadería pendiente de recibir."]);
            }

            $detallesOrden = OrdenCompraDetalle::query()
                ->where('orden_compra_id', $orden->id)
                ->with('presentacion:id,factor')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            [$serie, $numero] = $this->numerador->siguiente('NOTA_INGRESO');

            $recepcion = Recepcion::create([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'fecha' => $datos['fecha'],
                'orden_compra_id' => $orden->id,
                'proveedor_id' => $orden->proveedor_id,
                'almacen_id' => $datos['almacen_id'],
                'guia_remision' => filled($datos['guia_remision'] ?? null) ? mb_strtoupper(trim($datos['guia_remision'])) : null,
                'estado' => 'REGISTRADA',
                'estado_facturacion' => 'PENDIENTE',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $tipoCambio = (float) ($orden->tipo_cambio ?: 1);

            foreach (array_values($datos['items']) as $i => $item) {
                $detalleOrden = $detallesOrden->get((int) $item['orden_compra_detalle_id']);
                if (! $detalleOrden) {
                    throw ValidationException::withMessages(["items.{$i}.cantidad" => 'La línea no pertenece a la orden de compra.']);
                }

                $cantidad = round((float) $item['cantidad'], 3);
                $bonificacion = round((float) ($item['bonificacion'] ?? 0), 3);
                $pendiente = (float) $detalleOrden->cantidad - (float) $detalleOrden->cantidad_recibida;
                if ($cantidad > $pendiente + 0.0005) {
                    throw ValidationException::withMessages(["items.{$i}.cantidad" => 'Supera lo pendiente de la orden ('.round($pendiente, 3).').']);
                }

                // Valor al precio de la orden, con el descuento proporcional a lo recibido
                $descuento = (float) $detalleOrden->cantidad > 0
                    ? (float) $detalleOrden->descuento * $cantidad / (float) $detalleOrden->cantidad
                    : 0.0;
                $valor = max(0, $cantidad * (float) $detalleOrden->precio_unitario - $descuento) * $tipoCambio;
                $factor = (float) ($detalleOrden->presentacion?->factor ?? 1);
                $unidades = ($cantidad + $bonificacion) * $factor;
                $costo = $unidades > 0 ? $valor / $unidades : 0.0;

                $lote = $this->lotes->obtener($detalleOrden->producto_id, $item['numero_lote'], $item['fecha_vencimiento'], $orden->proveedor_id, "items.{$i}.fecha_vencimiento");

                $recepcion->detalles()->create([
                    'orden_compra_detalle_id' => $detalleOrden->id,
                    'producto_id' => $detalleOrden->producto_id,
                    'producto_presentacion_id' => $detalleOrden->producto_presentacion_id,
                    'lote_id' => $lote->id,
                    'cantidad' => $cantidad,
                    'bonificacion' => $bonificacion,
                    'factor' => $factor,
                    'cantidad_unidades' => $unidades,
                    'costo_unitario' => round($costo, 6),
                ]);

                if ($unidades > 0) {
                    $this->inventario->entrada((int) $datos['almacen_id'], $lote, 'COMPRA', $recepcion, $numero, $unidades, $costo, $usuario->id, "Recepción de {$orden->numero}");
                }

                $detalleOrden->cantidad_recibida = (float) $detalleOrden->cantidad_recibida + $cantidad;
                $detalleOrden->save();
            }

            CompraService::actualizarEstadoOrden($orden);

            return $recepcion;
        });
    }

    /** Anula la nota de ingreso: retira el stock y devuelve lo recibido a la orden. No se puede si ya se facturó. */
    public function anular(Recepcion $recepcion, User $usuario, ?string $motivo = null): void
    {
        DB::transaction(function () use ($recepcion, $usuario, $motivo) {
            $recepcion = Recepcion::query()->lockForUpdate()->findOrFail($recepcion->id);
            if ($recepcion->estado === 'ANULADA') {
                throw ValidationException::withMessages(['estado' => 'La nota de ingreso ya está anulada.']);
            }

            $detalles = RecepcionDetalle::query()->where('recepcion_id', $recepcion->id)->with('lote')->lockForUpdate()->get();
            if ($detalles->contains(fn (RecepcionDetalle $d) => (float) $d->cantidad_facturada > 0)) {
                throw ValidationException::withMessages(['estado' => 'La recepción ya tiene comprobantes de compra; anúlelos primero.']);
            }

            foreach ($detalles as $d) {
                if ((float) $d->cantidad_unidades > 0) {
                    $this->inventario->salida($recepcion->almacen_id, $d->lote, 'ANULACION', $recepcion, $recepcion->numero,
                        (float) $d->cantidad_unidades, (float) $d->costo_unitario, $usuario->id, 'Anulación de recepción');
                }
                $detalleOrden = OrdenCompraDetalle::query()->lockForUpdate()->find($d->orden_compra_detalle_id);
                if ($detalleOrden) {
                    $detalleOrden->cantidad_recibida = max(0, (float) $detalleOrden->cantidad_recibida - (float) $d->cantidad);
                    $detalleOrden->save();
                }
            }

            $recepcion->update([
                'estado' => 'ANULADA',
                'observacion' => trim(($recepcion->observacion ? $recepcion->observacion.' · ' : '').'Anulada'.($motivo ? ": {$motivo}" : '')),
            ]);

            $orden = OrdenCompra::query()->lockForUpdate()->find($recepcion->orden_compra_id);
            if ($orden && $orden->estado !== 'ANULADA') {
                CompraService::actualizarEstadoOrden($orden);
            }
        });
    }

    /** Recalcula si la recepción está pendiente, facturada en parte o facturada por completo. */
    public static function actualizarFacturacion(int $recepcionId): void
    {
        $detalles = RecepcionDetalle::query()->where('recepcion_id', $recepcionId)->get(['cantidad', 'cantidad_facturada']);
        $facturado = $detalles->sum(fn ($d) => (float) $d->cantidad_facturada);
        $completa = $detalles->every(fn ($d) => (float) $d->cantidad_facturada + 0.0005 >= (float) $d->cantidad);

        Recepcion::query()->whereKey($recepcionId)->update([
            'estado_facturacion' => $completa ? 'FACTURADA' : ($facturado > 0 ? 'PARCIAL' : 'PENDIENTE'),
        ]);
    }
}
