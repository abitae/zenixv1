<?php

namespace App\Services\Compras;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\TipoCambio;
use App\Models\Cotizaciones\CotizacionProveedor;
use App\Models\Cotizaciones\CotizacionProveedorDetalle;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Cotizaciones\SolicitudCotizacionDetalle;
use App\Models\Productos\ProductoPresentacion;
use App\Models\User;
use App\Services\Numerador;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio del módulo de cotizaciones de compra:
 * requerimiento → proveedores invitados → cotizaciones → comparativo → adjudicación por producto.
 */
class CotizacionService
{
    public const BORRADOR = 'BORRADOR';

    public const ENVIADA = 'ENVIADA';

    public const EN_EVALUACION = 'EN_EVALUACION';

    public const ADJUDICADA = 'ADJUDICADA';

    public const CERRADA = 'CERRADA';

    public const ANULADA = 'ANULADA';

    public function __construct(private Numerador $numerador) {}

    /* ---------------------------------------------------------------- Requerimiento */

    public function guardarRequerimiento(?SolicitudCotizacion $solicitud, array $datos, User $usuario): SolicitudCotizacion
    {
        return DB::transaction(function () use ($solicitud, $datos, $usuario) {
            if (! $solicitud) {
                [$serie, $numero] = $this->numerador->siguiente('SOLICITUD_COTIZACION');
                $solicitud = new SolicitudCotizacion([
                    'serie_id' => $serie->id,
                    'numero' => $numero,
                    'estado' => self::BORRADOR,
                    'user_id' => $usuario->id,
                ]);
            } else {
                $this->exigirEstado($solicitud, [self::BORRADOR, self::ENVIADA, self::EN_EVALUACION], 'editar');
            }

            $solicitud->fill(Arr::only($datos, ['fecha', 'fecha_limite', 'almacen_id', 'observacion']))->save();

            $this->sincronizarItems($solicitud, $datos['items']);
            $this->sincronizarProveedores($solicitud, $datos['proveedores']);

            return $solicitud;
        });
    }

    private function sincronizarItems(SolicitudCotizacion $solicitud, array $items): void
    {
        $conservar = [];
        foreach ($items as $item) {
            $detalle = isset($item['id'])
                ? $solicitud->detalles()->findOrFail($item['id'])
                : new SolicitudCotizacionDetalle(['solicitud_id' => $solicitud->id]);

            // Cambiar el producto o la presentación de un ítem ya cotizado invalidaría las ofertas
            if ($detalle->exists && $detalle->ofertas()->exists()
                && ((int) $detalle->producto_id !== (int) $item['producto_id'] || (int) $detalle->producto_presentacion_id !== (int) $item['producto_presentacion_id'])) {
                throw ValidationException::withMessages(['items' => 'No se puede cambiar el producto de un ítem que ya tiene cotizaciones.']);
            }

            $detalle->fill(Arr::only($item, ['producto_id', 'producto_presentacion_id', 'cantidad', 'especificaciones']))->save();
            $conservar[] = $detalle->id;
        }

        $quitar = $solicitud->detalles()->whereKeyNot($conservar);
        if ((clone $quitar)->whereHas('ofertas')->exists()) {
            throw ValidationException::withMessages(['items' => 'No se puede quitar un ítem que ya tiene cotizaciones registradas.']);
        }
        $quitar->delete();
    }

    private function sincronizarProveedores(SolicitudCotizacion $solicitud, array $proveedores): void
    {
        $ids = collect($proveedores)->pluck('proveedor_id')->map(fn ($id) => (int) $id);
        $conCotizacion = $solicitud->cotizaciones()->pluck('proveedor_id')->map(fn ($id) => (int) $id);

        if ($conCotizacion->diff($ids)->isNotEmpty()) {
            throw ValidationException::withMessages(['proveedores' => 'No se puede retirar a un proveedor que ya envió su cotización.']);
        }

        $actuales = $solicitud->invitaciones()->get()->keyBy('proveedor_id');
        foreach ($proveedores as $p) {
            $invitacion = $actuales[$p['proveedor_id']] ?? $solicitud->invitaciones()->make(['proveedor_id' => $p['proveedor_id']]);
            $invitacion->proveedor_contacto_id = $p['proveedor_contacto_id'] ?? null;
            if ($solicitud->estado !== self::BORRADOR && ! $invitacion->enviado_at) {
                $invitacion->enviado_at = now();
                $invitacion->asegurarToken();
            }
            $invitacion->save();
        }

        $solicitud->invitaciones()->whereNotIn('proveedor_id', $ids)->delete();
    }

    /** Marca el requerimiento como enviado a los proveedores invitados. */
    public function enviar(SolicitudCotizacion $solicitud): void
    {
        $this->exigirEstado($solicitud, [self::BORRADOR], 'enviar');

        if (! $solicitud->detalles()->exists() || ! $solicitud->invitaciones()->exists()) {
            throw ValidationException::withMessages(['estado' => 'Agregue al menos un producto y un proveedor antes de enviar.']);
        }

        DB::transaction(function () use ($solicitud) {
            // Cada proveedor recibe su propio enlace para llenar la cotización
            foreach ($solicitud->invitaciones()->get() as $invitacion) {
                $invitacion->enviado_at ??= now();
                $invitacion->asegurarToken()->save();
            }
            $solicitud->update(['estado' => self::ENVIADA]);
        });
    }

    public function anular(SolicitudCotizacion $solicitud): void
    {
        $this->exigirEstado($solicitud, [self::BORRADOR, self::ENVIADA, self::EN_EVALUACION, self::ADJUDICADA], 'anular');
        $this->exigirSinOrdenes($solicitud);

        DB::transaction(function () use ($solicitud) {
            $this->limpiarAdjudicacion($solicitud);
            $solicitud->update(['estado' => self::ANULADA]);
        });
    }

    /* ---------------------------------------------------------------- Cotizaciones */

    /** Registra o actualiza la cotización de un proveedor con sus precios por ítem. */
    public function registrarCotizacion(SolicitudCotizacion $solicitud, ?CotizacionProveedor $cotizacion, array $datos): CotizacionProveedor
    {
        $this->exigirEstado($solicitud, [self::BORRADOR, self::ENVIADA, self::EN_EVALUACION], 'registrar cotizaciones en');

        return DB::transaction(function () use ($solicitud, $cotizacion, $datos) {
            $cotizacion ??= new CotizacionProveedor(['solicitud_id' => $solicitud->id]);

            $tipoCambio = (float) ($datos['tipo_cambio'] ?? 0) ?: TipoCambio::para((int) $datos['moneda_id'], $datos['fecha']);
            $cotizacion->fill([
                ...Arr::only($datos, ['proveedor_id', 'numero_proveedor', 'fecha', 'valida_hasta', 'moneda_id', 'condicion_pago', 'dias_entrega']),
                'tipo_cambio' => $tipoCambio,
            ])->save();

            $items = $solicitud->detalles()->get()->keyBy('id');
            $presentaciones = ProductoPresentacion::query()
                ->whereIn('id', collect($datos['lineas'])->pluck('producto_presentacion_id')->filter())
                ->get()->keyBy('id');

            $subtotal = 0.0;
            foreach ($datos['lineas'] as $linea) {
                $item = $items[$linea['solicitud_detalle_id']];
                $disponible = (bool) $linea['disponible'];
                $presentacion = $presentaciones[$linea['producto_presentacion_id'] ?? $item->producto_presentacion_id]
                    ?? $item->presentacion;

                if ($presentacion->producto_id !== $item->producto_id) {
                    throw ValidationException::withMessages(['lineas' => 'La presentación ofertada no corresponde al producto solicitado.']);
                }

                $cantidad = $disponible ? (float) $linea['cantidad_ofertada'] : 0.0;
                $precio = $disponible ? (float) $linea['precio_unitario'] : 0.0;
                $descuento = $disponible ? (float) ($linea['descuento_porcentaje'] ?? 0) : 0.0;
                $bonificacion = $disponible ? (float) ($linea['bonificacion'] ?? 0) : 0.0;

                $detalle = $cotizacion->detalles()->firstOrNew(['solicitud_detalle_id' => $item->id]);
                $detalle->fill([
                    'producto_id' => $item->producto_id,
                    'producto_presentacion_id' => $presentacion->id,
                    'cantidad_ofertada' => $cantidad,
                    'precio_unitario' => $precio,
                    'descuento_porcentaje' => $descuento,
                    'bonificacion' => $bonificacion,
                    'precio_efectivo' => $disponible
                        ? self::precioEfectivo($precio, $descuento, $cantidad, $bonificacion, (float) $presentacion->factor, $tipoCambio)
                        : null,
                    'fecha_vencimiento_ofertada' => $disponible ? ($linea['fecha_vencimiento_ofertada'] ?? null) : null,
                    'dias_entrega' => $disponible ? ($linea['dias_entrega'] ?? $datos['dias_entrega'] ?? null) : null,
                    'disponible' => $disponible,
                ])->save();

                $subtotal += $cantidad * $precio * (1 - $descuento / 100);
            }

            $igv = (float) (Empresa::actual()?->igv_porcentaje ?? 18);
            $subtotal = round($subtotal, 2);
            $cotizacion->update([
                'subtotal' => $subtotal,
                'igv' => round($subtotal * $igv / 100, 2),
                'total' => round($subtotal * (1 + $igv / 100), 2),
            ]);

            // El proveedor queda como invitado que respondió (aunque no se le hubiera invitado antes)
            $invitacion = $solicitud->invitaciones()->firstOrNew(['proveedor_id' => $cotizacion->proveedor_id]);
            $invitacion->estado = 'RESPONDIO';
            $invitacion->enviado_at ??= now();
            $invitacion->asegurarToken()->save();

            if ($solicitud->estado !== self::EN_EVALUACION) {
                $solicitud->update(['estado' => self::EN_EVALUACION]);
            }

            return $cotizacion;
        });
    }

    public function eliminarCotizacion(SolicitudCotizacion $solicitud, CotizacionProveedor $cotizacion): void
    {
        $this->exigirEstado($solicitud, [self::ENVIADA, self::EN_EVALUACION], 'eliminar cotizaciones de');

        DB::transaction(function () use ($solicitud, $cotizacion) {
            $solicitud->invitaciones()->where('proveedor_id', $cotizacion->proveedor_id)->update(['estado' => 'PENDIENTE']);
            $cotizacion->delete();

            if (! $solicitud->cotizaciones()->exists()) {
                $solicitud->update(['estado' => self::ENVIADA]);
            }
        });
    }

    /**
     * Costo real por unidad mínima en moneda base, para comparar ofertas con distinta presentación,
     * moneda, descuento y bonificación (unidades sin costo).
     */
    public static function precioEfectivo(float $precio, float $descuento, float $cantidad, float $bonificacion, float $factor, float $tipoCambio): ?float
    {
        if ($cantidad <= 0 || $factor <= 0) {
            return null;
        }

        return round($precio * (1 - $descuento / 100) * $cantidad / ($cantidad + $bonificacion) / $factor * $tipoCambio, 6);
    }

    /* ---------------------------------------------------------------- Adjudicación */

    /**
     * Elige la oferta ganadora de cada producto. Un ítem sin oferta elegida queda desierto.
     * Elegir una oferta que no es la de menor precio efectivo exige indicar el motivo.
     *
     * @param  list<array{solicitud_detalle_id: int, cotizacion_detalle_id: ?int, motivo?: ?string}>  $selecciones
     */
    public function adjudicar(SolicitudCotizacion $solicitud, array $selecciones): void
    {
        $this->exigirEstado($solicitud, [self::EN_EVALUACION, self::ADJUDICADA], 'adjudicar');
        $this->exigirSinOrdenes($solicitud);

        $items = $solicitud->detalles()->with(['ofertas' => fn ($q) => $q->where('disponible', true)])->get()->keyBy('id');
        $errores = [];
        $elegidas = [];

        foreach ($selecciones as $i => $sel) {
            $item = $items[$sel['solicitud_detalle_id']] ?? null;
            if (! $item || empty($sel['cotizacion_detalle_id'])) {
                continue;
            }

            $oferta = $item->ofertas->firstWhere('id', (int) $sel['cotizacion_detalle_id']);
            if (! $oferta) {
                $errores["selecciones.{$i}.cotizacion_detalle_id"] = 'La oferta elegida no es válida para este producto.';

                continue;
            }

            $minimo = $item->ofertas->min('precio_efectivo');
            $esMejor = (float) $oferta->precio_efectivo <= (float) $minimo + 0.000001;
            if (! $esMejor && blank($sel['motivo'] ?? null)) {
                $errores["selecciones.{$i}.motivo"] = 'Indique por qué no se elige la oferta más económica.';

                continue;
            }

            $elegidas[$oferta->id] = $esMejor ? ($sel['motivo'] ?? null) : $sel['motivo'];
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        if (! $elegidas) {
            throw ValidationException::withMessages(['selecciones' => 'Elija la oferta ganadora de al menos un producto.']);
        }

        DB::transaction(function () use ($solicitud, $elegidas) {
            $this->limpiarAdjudicacion($solicitud);
            foreach ($elegidas as $ofertaId => $motivo) {
                CotizacionProveedorDetalle::query()->whereKey($ofertaId)->update([
                    'seleccionado' => true,
                    'motivo_seleccion' => filled($motivo) ? $motivo : null,
                ]);
            }
            $solicitud->update(['estado' => self::ADJUDICADA]);
        });
    }

    /** Deshace la adjudicación para volver a evaluar. */
    public function reabrir(SolicitudCotizacion $solicitud): void
    {
        $this->exigirEstado($solicitud, [self::ADJUDICADA], 'reabrir');
        $this->exigirSinOrdenes($solicitud);

        DB::transaction(function () use ($solicitud) {
            $this->limpiarAdjudicacion($solicitud);
            $solicitud->update(['estado' => self::EN_EVALUACION]);
        });
    }

    private function limpiarAdjudicacion(SolicitudCotizacion $solicitud): void
    {
        CotizacionProveedorDetalle::query()
            ->whereIn('cotizacion_id', $solicitud->cotizaciones()->select('id'))
            ->update(['seleccionado' => false, 'motivo_seleccion' => null]);
    }

    /* ---------------------------------------------------------------- Utilidades */

    private function exigirEstado(SolicitudCotizacion $solicitud, array $permitidos, string $accion): void
    {
        if (! in_array($solicitud->estado, $permitidos, true)) {
            $estado = mb_strtolower(str_replace('_', ' ', $solicitud->estado));
            throw ValidationException::withMessages(['estado' => "No se puede {$accion} un requerimiento en estado {$estado}."]);
        }
    }

    private function exigirSinOrdenes(SolicitudCotizacion $solicitud): void
    {
        if ($solicitud->ordenesCompra()->where('estado', '!=', 'ANULADA')->exists()) {
            throw ValidationException::withMessages(['estado' => 'El requerimiento ya tiene órdenes de compra emitidas.']);
        }
    }
}
