<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Compras\ReglasCotizacion;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Cotizaciones\CotizacionProveedor;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Cotizaciones\SolicitudCotizacionProveedor;
use App\Services\Compras\CotizacionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal público del proveedor: con el enlace único de su invitación llena (y corrige) su cotización
 * sin iniciar sesión, mientras el requerimiento no se adjudique.
 *
 * Solo expone lo que el proveedor necesita: los productos pedidos y su propia oferta.
 * Nunca muestra stock, otros proveedores ni sus precios.
 */
class CotizacionPortalController extends Controller
{
    /** Estados en los que el proveedor todavía puede enviar o corregir su cotización. */
    private const ABIERTO = [CotizacionService::ENVIADA, CotizacionService::EN_EVALUACION];

    public function __construct(private CotizacionService $servicio) {}

    public function show(string $token): Response
    {
        $invitacion = $this->invitacion($token);
        $solicitud = $invitacion->solicitud;
        $empresa = Empresa::actual();
        $cotizacion = $this->cotizacion($invitacion);

        return Inertia::render('portal/Cotizacion', [
            'token' => $token,
            'empresa' => [
                'nombre' => $empresa?->nombre_comercial ?: $empresa?->razon_social,
                'razon_social' => $empresa?->razon_social,
                'ruc' => $empresa?->ruc,
                'telefono' => $empresa?->telefono,
                'email' => $empresa?->email,
                'logo' => $empresa?->logo_url,
            ],
            'proveedor' => $invitacion->proveedor->only(['numero_documento', 'razon_social', 'moneda_id', 'dias_credito']),
            'requerimiento' => [
                'numero' => $solicitud->numero,
                'fecha' => $solicitud->fecha->toDateString(),
                'fecha_limite' => $solicitud->fecha_limite?->toDateString(),
                'observacion' => $solicitud->observacion,
                'entrega' => $solicitud->almacen?->only(['nombre', 'direccion']),
                'items' => $solicitud->detalles->map(fn ($d) => [
                    'id' => $d->id,
                    'cantidad' => (float) $d->cantidad,
                    'especificaciones' => $d->especificaciones,
                    'producto' => [
                        'codigo' => $d->producto->codigo,
                        'nombre' => $d->producto->nombre,
                        'laboratorio' => $d->producto->laboratorio?->nombre,
                    ],
                    'presentacion_id' => $d->producto_presentacion_id,
                    'presentaciones' => $d->producto->presentaciones
                        ->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->nombre, 'factor' => (float) $p->factor])
                        ->values(),
                ])->values(),
            ],
            'cotizacion' => $cotizacion ? [
                'numero_proveedor' => $cotizacion->numero_proveedor,
                'valida_hasta' => $cotizacion->valida_hasta?->toDateString(),
                'moneda_id' => $cotizacion->moneda_id,
                'condicion_pago' => $cotizacion->condicion_pago,
                'dias_entrega' => $cotizacion->dias_entrega,
                'actualizada' => $cotizacion->updated_at?->toIso8601String(),
                'lineas' => $cotizacion->detalles->map(fn ($l) => [
                    'solicitud_detalle_id' => $l->solicitud_detalle_id,
                    'disponible' => (bool) $l->disponible,
                    'producto_presentacion_id' => $l->producto_presentacion_id,
                    'cantidad_ofertada' => $l->disponible ? (float) $l->cantidad_ofertada : null,
                    'precio_unitario' => $l->disponible ? (float) $l->precio_unitario : null,
                    'descuento_porcentaje' => $l->disponible ? (float) $l->descuento_porcentaje : null,
                    'bonificacion' => $l->disponible ? (float) $l->bonificacion : null,
                    'fecha_vencimiento_ofertada' => $l->fecha_vencimiento_ofertada?->toDateString(),
                    'dias_entrega' => $l->dias_entrega,
                ])->values(),
            ] : null,
            'monedas' => Moneda::query()->where('activo', true)->orderByDesc('es_base')->get(['id', 'codigo', 'simbolo', 'nombre']),
            'igv' => (float) ($empresa?->igv_porcentaje ?? 18),
            'abierto' => in_array($solicitud->estado, self::ABIERTO, true),
            'cerrado_motivo' => $this->motivoCierre($solicitud),
        ]);
    }

    public function guardar(Request $request, string $token): RedirectResponse
    {
        $invitacion = $this->invitacion($token);
        $solicitud = $invitacion->solicitud;

        if (! in_array($solicitud->estado, self::ABIERTO, true)) {
            return back()->withErrors(['estado' => $this->motivoCierre($solicitud)]);
        }

        $datos = $request->validate([
            ...ReglasCotizacion::cabecera(),
            ...ReglasCotizacion::lineas($solicitud->detalles->pluck('id')->all()),
        ], [], ReglasCotizacion::atributos());

        // La fecha de la cotización es la del último envío; el tipo de cambio se toma de ese día
        $cotizacion = $this->cotizacion($invitacion);
        $nueva = ! $cotizacion;
        $this->servicio->registrarCotizacion($solicitud, $cotizacion, [
            ...$datos,
            'proveedor_id' => $invitacion->proveedor_id,
            'fecha' => now()->toDateString(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $nueva
                ? 'Cotización enviada. ¡Gracias! Puede corregirla con este mismo enlace mientras no se adjudique.'
                : 'Cotización actualizada.',
        ]);

        return to_route('portal.cotizacion.show', $token);
    }

    private function invitacion(string $token): SolicitudCotizacionProveedor
    {
        abort_if(strlen($token) < 32, 404);

        $invitacion = SolicitudCotizacionProveedor::query()
            ->where('token_respuesta', $token)
            ->with([
                'proveedor:id,numero_documento,razon_social,moneda_id,dias_credito',
                'solicitud.almacen:id,nombre,direccion',
                'solicitud.detalles' => fn ($q) => $q->orderBy('id'),
                'solicitud.detalles.producto:id,codigo,nombre,laboratorio_id',
                'solicitud.detalles.producto.laboratorio:id,nombre',
                'solicitud.detalles.producto.presentaciones' => fn ($q) => $q->where('activo', true)->orderBy('factor'),
            ])
            ->first();

        // El enlace deja de existir si el requerimiento se elimina o se quita al proveedor de la invitación
        abort_unless($invitacion && hash_equals((string) $invitacion->token_respuesta, $token), 404);

        return $invitacion;
    }

    private function cotizacion(SolicitudCotizacionProveedor $invitacion): ?CotizacionProveedor
    {
        return CotizacionProveedor::query()
            ->where('solicitud_id', $invitacion->solicitud_id)
            ->where('proveedor_id', $invitacion->proveedor_id)
            ->with('detalles')
            ->first();
    }

    private function motivoCierre(SolicitudCotizacion $solicitud): ?string
    {
        return match ($solicitud->estado) {
            CotizacionService::ENVIADA, CotizacionService::EN_EVALUACION => null,
            CotizacionService::ADJUDICADA, CotizacionService::CERRADA => 'Este requerimiento ya fue adjudicado; las cotizaciones están cerradas.',
            CotizacionService::ANULADA => 'Este requerimiento fue anulado.',
            default => 'Este requerimiento todavía no está abierto para cotizar.',
        };
    }
}
