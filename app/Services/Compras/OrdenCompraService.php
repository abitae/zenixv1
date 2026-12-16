<?php

namespace App\Services\Compras;

use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Empresa;
use App\Models\Cotizaciones\CotizacionProveedorDetalle;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\User;
use App\Services\Numerador;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Órdenes de compra generadas a partir de la adjudicación de un requerimiento:
 * una orden por cada proveedor ganador, con los productos que se le adjudicaron.
 */
class OrdenCompraService
{
    public function __construct(private Numerador $numerador) {}

    /**
     * @return Collection<int, OrdenCompra>
     */
    public function generarDesdeRequerimiento(SolicitudCotizacion $solicitud, User $usuario, string $fecha, ?string $observacion = null): Collection
    {
        return DB::transaction(function () use ($solicitud, $usuario, $fecha, $observacion) {
            // Bloquea el requerimiento para que dos usuarios no generen las órdenes a la vez
            $solicitud = SolicitudCotizacion::query()->lockForUpdate()->findOrFail($solicitud->id);

            if ($solicitud->estado !== CotizacionService::ADJUDICADA) {
                throw ValidationException::withMessages(['estado' => 'Solo se generan órdenes de compra de un requerimiento adjudicado.']);
            }
            if ($solicitud->ordenesCompra()->where('estado', '!=', 'ANULADA')->exists()) {
                throw ValidationException::withMessages(['estado' => 'Este requerimiento ya tiene órdenes de compra generadas.']);
            }

            $ganadoras = CotizacionProveedorDetalle::query()
                ->where('seleccionado', true)
                ->where('disponible', true)
                ->whereIn('cotizacion_id', $solicitud->cotizaciones()->select('id'))
                ->with(['cotizacion', 'solicitudDetalle'])
                ->orderBy('solicitud_detalle_id')
                ->get();

            if ($ganadoras->isEmpty()) {
                throw ValidationException::withMessages(['estado' => 'No hay productos adjudicados para generar órdenes de compra.']);
            }

            $igvPorcentaje = (float) (Empresa::actual()?->igv_porcentaje ?? 18);

            return $ganadoras
                ->groupBy(fn (CotizacionProveedorDetalle $o) => $o->cotizacion->proveedor_id)
                ->map(fn (Collection $ofertas) => $this->crearOrden($solicitud, $ofertas, $usuario, $fecha, $observacion, $igvPorcentaje))
                ->values();
        });
    }

    /**
     * Anula una orden que aún no recibió mercadería. Si era la única orden vigente del requerimiento,
     * este puede volver a generar sus órdenes.
     */
    public function anular(OrdenCompra $orden, ?string $motivo = null): void
    {
        DB::transaction(function () use ($orden, $motivo) {
            $orden = OrdenCompra::query()->lockForUpdate()->findOrFail($orden->id);

            if ($orden->estado === 'ANULADA') {
                throw ValidationException::withMessages(['estado' => 'La orden ya está anulada.']);
            }
            $recibida = $orden->compras()->where('estado', '!=', 'ANULADA')->exists()
                || $orden->detalles()->where('cantidad_recibida', '>', 0)->exists();
            if ($recibida) {
                throw ValidationException::withMessages(['estado' => 'La orden ya tiene mercadería recibida; anule primero sus recepciones y comprobantes.']);
            }

            $orden->update([
                'estado' => 'ANULADA',
                'observacion' => $motivo ? mb_substr(trim(($orden->observacion ? $orden->observacion.' · ' : '').'Anulada: '.$motivo), 0, 255) : $orden->observacion,
            ]);
        });
    }

    /** @param  Collection<int, CotizacionProveedorDetalle>  $ofertas */
    private function crearOrden(SolicitudCotizacion $solicitud, Collection $ofertas, User $usuario, string $fecha, ?string $observacion, float $igvPorcentaje): OrdenCompra
    {
        $cotizacion = $ofertas->first()->cotizacion;
        [$serie, $numero] = $this->numerador->siguiente('ORDEN_COMPRA');

        $diasEntrega = $ofertas->map(fn ($o) => $o->dias_entrega ?? $cotizacion->dias_entrega)->filter(fn ($d) => $d !== null)->max();

        $orden = OrdenCompra::create([
            'serie_id' => $serie->id,
            'numero' => $numero,
            'fecha' => $fecha,
            'proveedor_id' => $cotizacion->proveedor_id,
            'almacen_id' => $solicitud->almacen_id,
            'solicitud_cotizacion_id' => $solicitud->id,
            'moneda_id' => $cotizacion->moneda_id,
            'tipo_cambio' => $cotizacion->tipo_cambio,
            'condicion_pago' => $cotizacion->condicion_pago,
            'fecha_entrega' => $diasEntrega !== null ? Carbon::parse($fecha)->addDays((int) $diasEntrega)->toDateString() : null,
            'estado' => 'APROBADA',
            'user_id' => $usuario->id,
            'aprobado_por' => $usuario->id,
            'observacion' => $observacion ?: ($cotizacion->numero_proveedor ? "Según cotización N° {$cotizacion->numero_proveedor} del proveedor" : null),
        ]);

        $subtotal = 0.0;
        foreach ($ofertas as $oferta) {
            $cantidad = (float) $oferta->cantidad_ofertada;
            $bruto = $cantidad * (float) $oferta->precio_unitario;
            $descuento = round($bruto * (float) $oferta->descuento_porcentaje / 100, 2);
            $importe = round($bruto - $descuento, 2);
            $subtotal += $importe;

            $orden->detalles()->create([
                'producto_id' => $oferta->producto_id,
                'producto_presentacion_id' => $oferta->producto_presentacion_id,
                'cotizacion_detalle_id' => $oferta->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $oferta->precio_unitario,
                'descuento' => $descuento,
                'subtotal' => $importe,
            ]);

            // La bonificación del proveedor se recibe como una línea aparte sin costo
            if ((float) $oferta->bonificacion > 0) {
                $orden->detalles()->create([
                    'producto_id' => $oferta->producto_id,
                    'producto_presentacion_id' => $oferta->producto_presentacion_id,
                    'cotizacion_detalle_id' => $oferta->id,
                    'cantidad' => $oferta->bonificacion,
                    'precio_unitario' => 0,
                    'descuento' => 0,
                    'subtotal' => 0,
                ]);
            }
        }

        $subtotal = round($subtotal, 2);
        $igv = round($subtotal * $igvPorcentaje / 100, 2);
        $orden->update(['subtotal' => $subtotal, 'igv' => $igv, 'total' => $subtotal + $igv]);

        return $orden;
    }
}
