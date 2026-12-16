<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Http\Requests\Compras\ReglasCotizacion;
use App\Models\Cotizaciones\CotizacionProveedor;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Services\Compras\CotizacionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Cotizaciones recibidas de los proveedores y adjudicación por producto.
 */
class CotizacionCompraController extends Controller
{
    public function __construct(private CotizacionService $servicio) {}

    public function store(Request $request, SolicitudCotizacion $requerimiento): RedirectResponse
    {
        $cotizacion = $this->servicio->registrarCotizacion($requerimiento, null, $this->validar($request, $requerimiento, null));

        return $this->ok("Cotización de {$cotizacion->proveedor->razon_social} registrada.", $requerimiento, 'cotizaciones');
    }

    public function update(Request $request, SolicitudCotizacion $requerimiento, CotizacionProveedor $cotizacion): RedirectResponse
    {
        abort_unless($cotizacion->solicitud_id === $requerimiento->id, 404);
        $this->servicio->registrarCotizacion($requerimiento, $cotizacion, $this->validar($request, $requerimiento, $cotizacion));

        return $this->ok("Cotización de {$cotizacion->proveedor->razon_social} actualizada.", $requerimiento, 'cotizaciones');
    }

    public function destroy(SolicitudCotizacion $requerimiento, CotizacionProveedor $cotizacion): RedirectResponse
    {
        abort_unless($cotizacion->solicitud_id === $requerimiento->id, 404);
        $this->servicio->eliminarCotizacion($requerimiento, $cotizacion);

        return $this->ok('Cotización eliminada.', $requerimiento, 'cotizaciones');
    }

    public function adjudicar(Request $request, SolicitudCotizacion $requerimiento): RedirectResponse
    {
        $datos = $request->validate([
            'selecciones' => ['required', 'array'],
            'selecciones.*.solicitud_detalle_id' => ['required', 'integer'],
            'selecciones.*.cotizacion_detalle_id' => ['nullable', 'integer'],
            'selecciones.*.motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $this->servicio->adjudicar($requerimiento, $datos['selecciones']);

        return $this->ok('Adjudicación registrada. Cada producto queda asignado a su proveedor ganador.', $requerimiento, 'comparativo');
    }

    public function reabrir(SolicitudCotizacion $requerimiento): RedirectResponse
    {
        $this->servicio->reabrir($requerimiento);

        return $this->ok('Adjudicación deshecha: el requerimiento vuelve a evaluación.', $requerimiento, 'comparativo');
    }

    private function validar(Request $request, SolicitudCotizacion $solicitud, ?CotizacionProveedor $cotizacion): array
    {
        $items = $solicitud->detalles()->pluck('id')->all();

        return $request->validate([
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id'),
                Rule::unique('cotizaciones_proveedor')->where('solicitud_id', $solicitud->id)->ignore($cotizacion)],
            'fecha' => ['required', 'date'],
            'tipo_cambio' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            ...ReglasCotizacion::cabecera(),
            // Al registrar internamente se aceptan fechas pasadas (cotizaciones recibidas antes)
            'valida_hasta' => ['nullable', 'date', 'after_or_equal:fecha'],
            ...ReglasCotizacion::lineas($items),
            'lineas.*.fecha_vencimiento_ofertada' => ['nullable', 'date', 'after:fecha'],
        ], [
            'proveedor_id.unique' => 'Este proveedor ya tiene una cotización registrada en el requerimiento.',
        ], ReglasCotizacion::atributos());
    }

    private function ok(string $mensaje, SolicitudCotizacion $solicitud, string $pestana): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('compras.requerimientos.show', [$solicitud, 'pestana' => $pestana]);
    }
}
