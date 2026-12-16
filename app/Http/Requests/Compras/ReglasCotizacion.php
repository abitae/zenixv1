<?php

namespace App\Http\Requests\Compras;

use Closure;
use Illuminate\Validation\Rule;

/**
 * Reglas de validación de una cotización de proveedor, compartidas por el registro interno
 * (CotizacionCompraController) y el portal público del proveedor (PortalCotizacionController).
 */
final class ReglasCotizacion
{
    /** Condiciones comerciales de la cabecera (sin proveedor ni fecha, que dependen de quién registra). */
    public static function cabecera(): array
    {
        return [
            'numero_proveedor' => ['nullable', 'string', 'max:30'],
            'valida_hasta' => ['nullable', 'date', 'after_or_equal:today'],
            'moneda_id' => ['required', 'integer', Rule::exists('monedas', 'id')->where('activo', true)],
            'condicion_pago' => ['nullable', 'string', 'max:30', 'regex:/^(CONTADO|CREDITO_\d{1,3})$/'],
            'dias_entrega' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }

    /**
     * Precios por ítem del requerimiento.
     *
     * @param  list<int>  $items  Ids de los ítems (solicitud_cotizacion_detalles) del requerimiento
     */
    public static function lineas(array $items): array
    {
        return [
            'lineas' => ['required', 'array', 'min:1', function (string $attr, mixed $valor, Closure $fail) {
                if (! collect($valor)->contains(fn ($l) => filter_var($l['disponible'] ?? false, FILTER_VALIDATE_BOOLEAN))) {
                    $fail('La cotización debe ofertar al menos un producto.');
                }
            }],
            'lineas.*.solicitud_detalle_id' => ['required', 'integer', 'distinct', Rule::in($items)],
            'lineas.*.disponible' => ['required', 'boolean'],
            'lineas.*.producto_presentacion_id' => ['nullable', 'required_if_accepted:lineas.*.disponible', 'integer'],
            'lineas.*.cantidad_ofertada' => ['nullable', 'required_if_accepted:lineas.*.disponible', 'numeric', 'gt:0', 'max:9999999'],
            'lineas.*.precio_unitario' => ['nullable', 'required_if_accepted:lineas.*.disponible', 'numeric', 'gt:0', 'max:99999999'],
            'lineas.*.descuento_porcentaje' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lineas.*.bonificacion' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lineas.*.fecha_vencimiento_ofertada' => ['nullable', 'date', 'after:today'],
            'lineas.*.dias_entrega' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }

    public static function atributos(): array
    {
        return [
            'proveedor_id' => 'proveedor',
            'numero_proveedor' => 'N° de cotización',
            'valida_hasta' => 'validez',
            'moneda_id' => 'moneda',
            'tipo_cambio' => 'tipo de cambio',
            'condicion_pago' => 'condición de pago',
            'dias_entrega' => 'plazo de entrega',
            'lineas.*.producto_presentacion_id' => 'presentación',
            'lineas.*.cantidad_ofertada' => 'cantidad',
            'lineas.*.precio_unitario' => 'precio',
            'lineas.*.descuento_porcentaje' => 'descuento',
            'lineas.*.bonificacion' => 'bonificación',
            'lineas.*.fecha_vencimiento_ofertada' => 'vencimiento',
            'lineas.*.dias_entrega' => 'días de entrega',
        ];
    }
}
