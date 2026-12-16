<?php

namespace App\Services\Compras;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Compras\OrdenCompraDetalle;
use App\Models\Configuracion\Empresa;
use App\Models\Inventario\RecepcionDetalle;
use App\Models\Productos\ProductoPresentacion;
use App\Models\User;
use App\Services\Inventario\MovimientoInventario;
use App\Services\Inventario\RecepcionService;
use App\Services\Inventario\RegistroLotes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Comprobantes de compra y cuenta por pagar (saldo = total).
 * - Con orden de compra: factura lo que el almacén ya recibió (notas de ingreso). No mueve stock; si el precio
 *   facturado difiere del de la orden, ajusta el costo del inventario.
 * - Sin orden de compra (compra directa): ingresa la mercadería al almacén por lote.
 */
class CompraService
{
    /** Tipos de comprobante que se pueden registrar como compra. */
    public const TIPOS = ['BOLETA', 'FACTURA', 'NOTA_VENTA', 'OTRO'];

    /** Tipos que discriminan IGV; la nota de venta y otros documentos se registran sin IGV. */
    public const TIPOS_CON_IGV = ['FACTURA', 'BOLETA'];

    /** Estados de la orden de compra que aún esperan mercadería. */
    public const ORDENES_PENDIENTES = ['APROBADA', 'PARCIAL'];

    public function __construct(
        private MovimientoInventario $inventario,
        private RegistroLotes $lotes,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  Datos validados por ComprobanteCompraController.
     */
    public function registrar(array $datos, User $usuario): Compra
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $orden = null;
            if (! empty($datos['orden_compra_id'])) {
                $orden = OrdenCompra::query()->lockForUpdate()->findOrFail($datos['orden_compra_id']);
                if ($orden->estado === 'ANULADA') {
                    throw ValidationException::withMessages(['orden_compra_id' => "La orden {$orden->numero} está anulada."]);
                }
                if ($orden->proveedor_id !== (int) $datos['proveedor_id']) {
                    throw ValidationException::withMessages(['proveedor_id' => 'El proveedor no coincide con el de la orden de compra.']);
                }
            }

            $serie = mb_strtoupper(trim($datos['serie']));
            $numero = trim($datos['numero']);
            $existe = Compra::query()
                ->where('proveedor_id', $datos['proveedor_id'])
                ->where('tipo_comprobante', $datos['tipo_comprobante'])
                ->where('serie', $serie)
                ->whereIn('numero', self::variantesNumero($numero))
                ->exists();
            if ($existe) {
                throw ValidationException::withMessages(['numero' => "El comprobante {$serie}-{$numero} de este proveedor ya está registrado."]);
            }

            $tipoCambio = (float) $datos['tipo_cambio'];
            $igvPorcentaje = in_array($datos['tipo_comprobante'], self::TIPOS_CON_IGV, true)
                ? (float) (Empresa::actual()?->igv_porcentaje ?? 18)
                : 0.0;

            // Importes por línea y totales
            $lineas = collect($datos['items'])->values()->map(function (array $item) {
                $bruto = (float) $item['cantidad'] * (float) $item['precio_unitario'];
                $descuento = round((float) ($item['descuento'] ?? 0), 2);

                return [...$item, 'descuento' => $descuento, 'subtotal' => round($bruto - $descuento, 2)];
            });
            foreach ($lineas as $i => $l) {
                if ($l['subtotal'] < 0) {
                    throw ValidationException::withMessages(["items.{$i}.descuento" => 'El descuento supera el importe de la línea.']);
                }
            }
            $subtotal = round($lineas->sum('subtotal'), 2);
            $igv = round($subtotal * $igvPorcentaje / 100, 2);
            $total = round($subtotal + $igv, 2);

            $compra = Compra::create([
                'proveedor_id' => $datos['proveedor_id'],
                'almacen_id' => $datos['almacen_id'],
                'orden_compra_id' => $orden?->id,
                'ingresa_stock' => ! $orden,
                'tipo_comprobante' => $datos['tipo_comprobante'],
                'serie' => $serie,
                'numero' => $numero,
                'fecha_emision' => $datos['fecha_emision'],
                'fecha_vencimiento_pago' => $datos['fecha_vencimiento_pago'] ?? null,
                'moneda_id' => $datos['moneda_id'],
                'tipo_cambio' => $tipoCambio,
                'subtotal' => $subtotal,
                'igv' => $igv,
                'total' => $total,
                'saldo' => $total,
                'estado' => 'REGISTRADA',
                'estado_pago' => $total > 0 ? 'PENDIENTE' : 'PAGADO',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $orden
                ? $this->facturarRecepciones($compra, $orden, $lineas->all(), $tipoCambio, $usuario)
                : $this->ingresarCompraDirecta($compra, $lineas->all(), $tipoCambio, $usuario);

            return $compra;
        });
    }

    /** Anula el comprobante y elimina la deuda. Si ingresó stock lo retira; si facturaba recepciones, las libera. */
    public function anular(Compra $compra, User $usuario): void
    {
        DB::transaction(function () use ($compra, $usuario) {
            $compra = Compra::query()->lockForUpdate()->findOrFail($compra->id);

            if ($compra->estado === 'ANULADA') {
                throw ValidationException::withMessages(['estado' => 'El comprobante ya está anulado.']);
            }
            if ($compra->pagosAplicados()->whereHas('pago', fn ($q) => $q->where('estado', '!=', 'ANULADO'))->exists()) {
                throw ValidationException::withMessages(['estado' => 'El comprobante tiene pagos registrados; anúlelos primero en Cuentas por pagar.']);
            }

            $referencia = $compra->numero_completo;
            $compra->load(['detalles.lote']);
            $recepciones = [];

            foreach ($compra->detalles as $detalle) {
                if ($detalle->recepcion_detalle_id) {
                    // Factura de una recepción: se revierte el ajuste de costo y queda otra vez por facturar
                    $recibido = RecepcionDetalle::query()->with('recepcion:id,almacen_id')->lockForUpdate()->find($detalle->recepcion_detalle_id);
                    if ($recibido) {
                        if ($detalle->lote) {
                            $diferencia = ((float) $recibido->costo_unitario - (float) $detalle->costo_unitario) * (float) $detalle->cantidad_unidades;
                            $this->inventario->ajusteCosto($recibido->recepcion->almacen_id, $detalle->lote, $compra, $referencia, $diferencia, $usuario->id, 'Anulación de compra');
                        }
                        $recibido->cantidad_facturada = max(0, (float) $recibido->cantidad_facturada - (float) $detalle->cantidad);
                        $recibido->save();
                        $recepciones[$recibido->recepcion_id] = true;
                    }

                    continue;
                }

                if ($compra->ingresa_stock && $detalle->lote && (float) $detalle->cantidad_unidades > 0) {
                    $this->inventario->salida($compra->almacen_id, $detalle->lote, 'ANULACION', $compra, $referencia,
                        (float) $detalle->cantidad_unidades, (float) $detalle->costo_unitario, $usuario->id, 'Anulación de compra');
                }
                // Compras anteriores a las recepciones: el comprobante también había recibido la orden
                if ($compra->ingresa_stock && $detalle->orden_compra_detalle_id) {
                    $detalleOrden = OrdenCompraDetalle::query()->lockForUpdate()->find($detalle->orden_compra_detalle_id);
                    if ($detalleOrden) {
                        $detalleOrden->cantidad_recibida = max(0, (float) $detalleOrden->cantidad_recibida - (float) $detalle->cantidad);
                        $detalleOrden->save();
                    }
                }
            }

            $compra->update(['estado' => 'ANULADA', 'saldo' => 0]);

            foreach (array_keys($recepciones) as $id) {
                RecepcionService::actualizarFacturacion($id);
            }
            if ($compra->orden_compra_id && $compra->ingresa_stock) {
                $orden = OrdenCompra::query()->lockForUpdate()->find($compra->orden_compra_id);
                if ($orden && $orden->estado !== 'ANULADA') {
                    self::actualizarEstadoOrden($orden);
                }
            }
        });
    }

    /**
     * Líneas que facturan lo recibido en notas de ingreso de la orden. No mueven cantidades.
     *
     * @param  list<array<string, mixed>>  $lineas
     */
    private function facturarRecepciones(Compra $compra, OrdenCompra $orden, array $lineas, float $tipoCambio, User $usuario): void
    {
        $referencia = $compra->numero_completo;
        $recepciones = [];

        foreach ($lineas as $i => $l) {
            if (empty($l['recepcion_detalle_id'])) {
                throw ValidationException::withMessages(["items.{$i}.producto_id" => 'Con orden de compra solo se factura lo que el almacén ya recibió.']);
            }

            $recibido = RecepcionDetalle::query()
                ->with(['recepcion:id,orden_compra_id,almacen_id,estado', 'lote'])
                ->lockForUpdate()
                ->find($l['recepcion_detalle_id']);
            if (! $recibido || $recibido->recepcion->orden_compra_id !== $orden->id || $recibido->recepcion->estado === 'ANULADA'
                || $recibido->producto_id !== (int) $l['producto_id']) {
                throw ValidationException::withMessages(["items.{$i}.producto_id" => 'La línea no corresponde a una recepción vigente de la orden.']);
            }

            $cantidad = (float) $l['cantidad'];
            $porFacturar = $recibido->porFacturar();
            if ($cantidad > $porFacturar + 0.0005) {
                throw ValidationException::withMessages(["items.{$i}.cantidad" => 'Supera lo recibido pendiente de facturar ('.$porFacturar.').']);
            }

            // Unidades de la recepción que corresponden a la parte facturada (incluye su bonificación)
            $unidades = (float) $recibido->cantidad > 0
                ? round((float) $recibido->cantidad_unidades * $cantidad / (float) $recibido->cantidad, 3)
                : 0.0;
            $costo = $unidades > 0 ? $l['subtotal'] * $tipoCambio / $unidades : 0.0;

            $compra->detalles()->create([
                'orden_compra_detalle_id' => $recibido->orden_compra_detalle_id,
                'recepcion_detalle_id' => $recibido->id,
                'producto_id' => $recibido->producto_id,
                'producto_presentacion_id' => $recibido->producto_presentacion_id,
                'lote_id' => $recibido->lote_id,
                'numero_lote' => $recibido->lote->numero_lote,
                'fecha_vencimiento' => $recibido->lote->fecha_vencimiento,
                'cantidad' => $cantidad,
                'factor' => $recibido->factor,
                'cantidad_unidades' => $unidades,
                'bonificacion' => 0,
                'precio_unitario' => $l['precio_unitario'],
                'descuento' => $l['descuento'],
                'costo_unitario' => round($costo, 6),
                'subtotal' => $l['subtotal'],
            ]);

            // Precio distinto al de la orden: el inventario se revaloriza con la diferencia
            $diferencia = ($costo - (float) $recibido->costo_unitario) * $unidades;
            $this->inventario->ajusteCosto($recibido->recepcion->almacen_id, $recibido->lote, $compra, $referencia, $diferencia, $usuario->id, 'Diferencia de precio con la orden');

            $recibido->cantidad_facturada = (float) $recibido->cantidad_facturada + $cantidad;
            $recibido->save();
            $recepciones[$recibido->recepcion_id] = true;
        }

        foreach (array_keys($recepciones) as $id) {
            RecepcionService::actualizarFacturacion($id);
        }
    }

    /**
     * Compra sin orden: la mercadería ingresa al almacén con el comprobante.
     *
     * @param  list<array<string, mixed>>  $lineas
     */
    private function ingresarCompraDirecta(Compra $compra, array $lineas, float $tipoCambio, User $usuario): void
    {
        $referencia = $compra->numero_completo;

        foreach ($lineas as $i => $l) {
            $presentacion = ProductoPresentacion::query()->findOrFail($l['producto_presentacion_id']);
            $factor = (float) $presentacion->factor;
            $bonificacion = (float) ($l['bonificacion'] ?? 0);
            $unidades = ((float) $l['cantidad'] + $bonificacion) * $factor;
            $costo = $unidades > 0 ? $l['subtotal'] * $tipoCambio / $unidades : 0.0;

            $lote = $this->lotes->obtener((int) $l['producto_id'], (string) $l['numero_lote'], (string) $l['fecha_vencimiento'], $compra->proveedor_id, "items.{$i}.fecha_vencimiento");

            $compra->detalles()->create([
                'producto_id' => $l['producto_id'],
                'producto_presentacion_id' => $presentacion->id,
                'lote_id' => $lote->id,
                'numero_lote' => $lote->numero_lote,
                'fecha_vencimiento' => $lote->fecha_vencimiento,
                'cantidad' => $l['cantidad'],
                'factor' => $factor,
                'cantidad_unidades' => $unidades,
                'bonificacion' => $bonificacion,
                'precio_unitario' => $l['precio_unitario'],
                'descuento' => $l['descuento'],
                'costo_unitario' => round($costo, 6),
                'subtotal' => $l['subtotal'],
            ]);

            if ($unidades > 0) {
                $this->inventario->entrada($compra->almacen_id, $lote, 'COMPRA', $compra, $referencia, $unidades, $costo, $usuario->id);
            }
        }
    }

    /**
     * Formas equivalentes de un número de comprobante: "123", "00000123"… evitan duplicados por ceros a la izquierda.
     *
     * @return list<string>
     */
    public static function variantesNumero(string $numero): array
    {
        $numero = trim($numero);
        $base = ltrim($numero, '0') ?: '0';

        return array_values(array_unique([$numero, $base, str_pad($base, 8, '0', STR_PAD_LEFT)]));
    }

    /** Fecha de vencimiento del pago según la condición ("CREDITO_30" → emisión + 30 días). */
    public static function vencimientoSegunCondicion(?string $condicion, string $fechaEmision): ?string
    {
        $dias = preg_match('/^CREDITO_(\d+)$/', (string) $condicion, $m) ? (int) $m[1] : 0;

        return Carbon::parse($fechaEmision)->addDays($dias)->toDateString();
    }

    /** Estado de la orden según lo recibido: APROBADA, PARCIAL o RECIBIDA. */
    public static function actualizarEstadoOrden(OrdenCompra $orden): void
    {
        $detalles = OrdenCompraDetalle::query()->where('orden_compra_id', $orden->id)->get(['cantidad', 'cantidad_recibida']);
        $recibido = $detalles->sum(fn ($d) => (float) $d->cantidad_recibida);
        $completa = $detalles->every(fn ($d) => (float) $d->cantidad_recibida + 0.0005 >= (float) $d->cantidad);

        $orden->update(['estado' => $completa ? 'RECIBIDA' : ($recibido > 0 ? 'PARCIAL' : 'APROBADA')]);
    }
}
