<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Ventas\Concerns\DocumentoVenta;
use App\Models\Ventas\PedidoVenta;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Ventas\CotizacionVentaService;
use App\Services\Ventas\OpcionesVenta;
use App\Services\Ventas\TrazabilidadVentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cotizaciones al cliente: BORRADOR → ENVIADA → ACEPTADA | RECHAZADA | VENCIDA → CONVERTIDA; ANULADA.
 */
class CotizacionVentaController extends Controller
{
    use DocumentoVenta;
    use ExportaCsv;
    use RangoFechas;

    public function __construct(private CotizacionVentaService $servicio, private OpcionesVenta $opciones) {}

    protected function tipo(): string
    {
        return PedidoVenta::COTIZACION;
    }

    protected function seccion(): string
    {
        return 'cotizaciones';
    }

    protected function etiqueta(): string
    {
        return 'Cotización';
    }

    public function index(Request $request): Response|StreamedResponse
    {
        $this->servicio->vencerPendientes();

        return $this->listar($request, CotizacionVentaService::ESTADOS);
    }

    public function create(Request $request): Response
    {
        return $this->formulario($request, null, $this->opciones);
    }

    public function store(Request $request): RedirectResponse
    {
        $cotizacion = $this->servicio->guardar(null, $this->validarDocumento($request), $request->user());

        return $this->ok("Cotización {$cotizacion->numero} registrada.", $cotizacion);
    }

    public function show(PedidoVenta $cotizacion, TrazabilidadVentas $trazabilidad): Response
    {
        $this->exigirTipo($cotizacion);
        $this->servicio->vencerPendientes();

        return Inertia::render('ventas/cotizaciones/Detalle', [
            'documento' => $this->detalle($cotizacion->refresh(), $this->opciones, $trazabilidad),
        ]);
    }

    public function edit(Request $request, PedidoVenta $cotizacion): Response|RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        if (! in_array($cotizacion->estado, CotizacionVentaService::EDITABLES, true)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Esta cotización ya no se puede editar.']);

            return to_route('ventas.cotizaciones.show', $cotizacion);
        }

        return $this->formulario($request, $cotizacion, $this->opciones);
    }

    public function update(Request $request, PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $enviada = $cotizacion->estado === CotizacionVentaService::ENVIADA;
        $this->servicio->guardar($cotizacion, $this->validarDocumento($request), $request->user());

        return $this->ok("Cotización {$cotizacion->numero} actualizada".($enviada ? '; volvió a borrador para enviarla de nuevo.' : '.'), $cotizacion);
    }

    public function enviar(PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $this->servicio->enviar($cotizacion);

        return $this->ok("Cotización {$cotizacion->numero} marcada como enviada al cliente.", $cotizacion);
    }

    public function aceptar(PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $this->servicio->aceptar($cotizacion);

        return $this->ok("Cotización {$cotizacion->numero} aceptada por el cliente.", $cotizacion);
    }

    public function rechazar(Request $request, PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:255']], [], ['motivo' => 'motivo del rechazo']);
        $this->servicio->rechazar($cotizacion, $datos['motivo']);

        return $this->ok("Cotización {$cotizacion->numero} rechazada.", $cotizacion);
    }

    public function convertir(Request $request, PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $pedido = $this->servicio->convertirEnPedido($cotizacion, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Pedido {$pedido->numero} generado desde la cotización {$cotizacion->numero}. Revíselo y apruébelo para reservar el stock."]);

        return $request->user()->puede('ventas.pedidos.ver')
            ? to_route('ventas.pedidos.show', $pedido)
            : to_route('ventas.cotizaciones.show', $cotizacion);
    }

    public function anular(Request $request, PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:255']], [], ['motivo' => 'motivo de anulación']);
        $this->servicio->anular($cotizacion, $datos['motivo']);

        return $this->ok("Cotización {$cotizacion->numero} anulada.", $cotizacion);
    }

    public function duplicar(Request $request, PedidoVenta $cotizacion): RedirectResponse
    {
        $this->exigirTipo($cotizacion);
        $nueva = $this->servicio->duplicar($cotizacion, $request->user());

        return $this->ok("Cotización {$nueva->numero} creada como copia de {$cotizacion->numero}.", $nueva);
    }

    public function pdf(Request $request, PedidoVenta $cotizacion, GeneradorPdf $pdf): RespuestaHttp
    {
        $this->exigirTipo($cotizacion);

        return $this->generarPdf($request, $cotizacion, $pdf);
    }
}
