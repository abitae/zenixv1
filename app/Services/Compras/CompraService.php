<?php

namespace App\Services\Compras;

use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Compras\OrdenCompraDetalle;
use App\Models\Configuracion\Empresa;
use App\Models\Inventario\Lote;
use App\Models\Productos\ProductoPresentacion;
use App\Models\User;
use App\Services\Inventario\MovimientoInventario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Comprobantes de compra: al registrarlos ingresa la mercadería al almacén (por lote), se actualiza
 * lo recibido de la orden de compra y nace la cuenta por pagar (saldo = total).
 */
class CompraService
{
    /** Tipos de comprobante que se pueden registrar como compra. */
    public const TIPOS = ['BOLETA', 'FACTURA', 'NOTA_VENTA', 'OTRO'];

    /** Tipos que discriminan IGV; la nota de venta y otros documentos se registran sin IGV. */
    public const TIPOS_CON_IGV = ['FACTURA', 'BOLETA'];

    /** Estados de la orden de compra que aún esperan mercadería. */
    public const ORDENES_PENDIENTES = ['APROBADA', 'PARCIAL'];

    public function __construct(private MovimientoInventario $inventario) {}

    /**
     * @param  array<string, mixed>  $datos  Datos validados por ComprobanteCompraController.
     */
    public function registrar(array $datos, User $usuario): Compra
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $orden = null;
            if (! empty($datos['orden_compra_id'])) {
                $orden = OrdenCompra::query()->lockForUpdate()->findOrFail($datos['orden_compra_id']);
                if (! in_array($orden->estado, self::ORDENES_PENDIENTES, true)) {
                    throw ValidationException::withMessages(['orden_compra_id' => "La orden {$orden->numero} no tiene mercadería pendiente de recibir."]);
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
            $lineas = collect($datos['items'])->map(function (array $item) {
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
            $referencia = "{$serie}-{$numero}";

            $detallesOrden = $orden
                ? OrdenCompraDetalle::query()->where('orden_compra_id', $orden->id)->lockForUpdate()->get()->keyBy('id')
                : collect();

            foreach ($lineas as $i => $l) {
                $presentacion = ProductoPresentacion::query()->findOrFail($l['producto_presentacion_id']);
                $factor = (float) $presentacion->factor;
                $bonificacion = (float) ($l['bonificacion'] ?? 0);
                $unidades = ((float) $l['cantidad'] + $bonificacion) * $factor;
                $costo = $unidades > 0 ? $l['subtotal'] * $tipoCambio / $unidades : 0.0;

                $lote = $this->lote($l, (int) $datos['proveedor_id'], $i);

                $detalleOrdenId = null;
                if (! empty($l['orden_compra_detalle_id'])) {
                    $detalleOrden = $detallesOrden->get((int) $l['orden_compra_detalle_id']);
                    if (! $detalleOrden || $detalleOrden->producto_id !== (int) $l['producto_id']) {
                        throw ValidationException::withMessages(["items.{$i}.producto_id" => 'La línea no pertenece a la orden de compra.']);
                    }
                    $pendiente = (float) $detalleOrden->cantidad - (float) $detalleOrden->cantidad_recibida;
                    if ((float) $l['cantidad'] > $pendiente + 0.0005) {
                        throw ValidationException::withMessages(["items.{$i}.cantidad" => 'Supera lo pendiente de la orden ('.round($pendiente, 3).').']);
                    }
                    $detalleOrden->cantidad_recibida = (float) $detalleOrden->cantidad_recibida + (float) $l['cantidad'];
                    $detalleOrden->save();
                    $detalleOrdenId = $detalleOrden->id;
                }

                $compra->detalles()->create([
                    'orden_compra_detalle_id' => $detalleOrdenId,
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
                    $this->inventario->entrada((int) $datos['almacen_id'], $lote, 'COMPRA', $compra, $referencia, $unidades, $costo, $usuario->id);
                }
            }

            if ($orden) {
                $this->actualizarEstadoOrden($orden);
            }

            return $compra;
        });
    }

    /** Anula el comprobante: retira la mercadería, devuelve lo recibido a la orden y elimina la deuda. */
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

            foreach ($compra->detalles as $detalle) {
                if ($detalle->lote && (float) $detalle->cantidad_unidades > 0) {
                    $this->inventario->salida($compra->almacen_id, $detalle->lote, 'ANULACION', $compra, $referencia,
                        (float) $detalle->cantidad_unidades, (float) $detalle->costo_unitario, $usuario->id, 'Anulación de compra');
                }
                if ($detalle->orden_compra_detalle_id) {
                    $detalleOrden = OrdenCompraDetalle::query()->lockForUpdate()->find($detalle->orden_compra_detalle_id);
                    if ($detalleOrden) {
                        $detalleOrden->cantidad_recibida = max(0, (float) $detalleOrden->cantidad_recibida - (float) $detalle->cantidad);
                        $detalleOrden->save();
                    }
                }
            }

            $compra->update(['estado' => 'ANULADA', 'saldo' => 0]);

            if ($compra->orden_compra_id) {
                $orden = OrdenCompra::query()->lockForUpdate()->find($compra->orden_compra_id);
                if ($orden && $orden->estado !== 'ANULADA') {
                    $this->actualizarEstadoOrden($orden);
                }
            }
        });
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

    private function lote(array $linea, int $proveedorId, int $indice): Lote
    {
        $numero = mb_strtoupper(trim($linea['numero_lote']));
        $lote = Lote::query()->where('producto_id', $linea['producto_id'])->where('numero_lote', $numero)->first();

        if ($lote) {
            if ($lote->fecha_vencimiento->toDateString() !== Carbon::parse($linea['fecha_vencimiento'])->toDateString()) {
                throw ValidationException::withMessages([
                    "items.{$indice}.fecha_vencimiento" => "El lote {$numero} ya existe con vencimiento {$lote->fecha_vencimiento->format('d/m/Y')}.",
                ]);
            }

            return $lote;
        }

        return Lote::create([
            'producto_id' => $linea['producto_id'],
            'numero_lote' => $numero,
            'fecha_vencimiento' => $linea['fecha_vencimiento'],
            'estado' => 'LIBERADO',
            'proveedor_id' => $proveedorId,
        ]);
    }

    private function actualizarEstadoOrden(OrdenCompra $orden): void
    {
        $detalles = OrdenCompraDetalle::query()->where('orden_compra_id', $orden->id)->get(['cantidad', 'cantidad_recibida']);
        $recibido = $detalles->sum(fn ($d) => (float) $d->cantidad_recibida);
        $completa = $detalles->every(fn ($d) => (float) $d->cantidad_recibida + 0.0005 >= (float) $d->cantidad);

        $orden->update(['estado' => $completa ? 'RECIBIDA' : ($recibido > 0 ? 'PARCIAL' : 'APROBADA')]);
    }
}
