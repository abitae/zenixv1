<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Ventas\Concerns\DocumentoVenta;
use App\Models\Ventas\PedidoVenta;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Ventas\OpcionesVenta;
use App\Services\Ventas\PedidoVentaService;
use App\Services\Ventas\TrazabilidadVentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pedidos de venta: BORRADOR → APROBADO (reserva stock) → PARCIAL → FACTURADO; VENCIDO y ANULADO liberan la reserva.
 */
class PedidoVentaController extends Controller
{
    use DocumentoVenta;
    use ExportaCsv;
    use RangoFechas;

    public function __construct(private PedidoVentaService $servicio, private OpcionesVenta $opciones) {}

    protected function tipo(): string
    {
        return PedidoVenta::PEDIDO;
    }

    protected function seccion(): string
    {
        return 'pedidos';
    }

    protected function etiqueta(): string
    {
        return 'Pedido';
    }

    public function index(Request $request): Response|StreamedResponse
    {
        return $this->listar($request, PedidoVentaService::ESTADOS);
    }

    public function create(Request $request): Response
    {
        return $this->formulario($request, null, $this->opciones);
    }

    public function store(Request $request): RedirectResponse
    {
        $pedido = $this->servicio->guardar(null, $this->validarDocumento($request), $request->user());

        return $this->ok("Pedido {$pedido->numero} registrado. Apruébelo para reservar el stock.", $pedido);
    }

    public function show(PedidoVenta $pedido, TrazabilidadVentas $trazabilidad): Response
    {
        $this->exigirTipo($pedido);

        return Inertia::render('ventas/pedidos/Detalle', [
            'documento' => $this->detalle($pedido, $this->opciones, $trazabilidad),
        ]);
    }

    public function edit(Request $request, PedidoVenta $pedido): Response|RedirectResponse
    {
        $this->exigirTipo($pedido);
        if ($pedido->estado !== PedidoVentaService::BORRADOR) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se editan pedidos en borrador.']);

            return to_route('ventas.pedidos.show', $pedido);
        }

        return $this->formulario($request, $pedido, $this->opciones);
    }

    public function update(Request $request, PedidoVenta $pedido): RedirectResponse
    {
        $this->exigirTipo($pedido);
        $this->servicio->guardar($pedido, $this->validarDocumento($request), $request->user());

        return $this->ok("Pedido {$pedido->numero} actualizado.", $pedido);
    }

    public function aprobar(Request $request, PedidoVenta $pedido): RedirectResponse
    {
        $this->exigirTipo($pedido);
        $this->servicio->aprobar($pedido, $request->user());

        return $this->ok("Pedido {$pedido->numero} aprobado; el stock quedó reservado.", $pedido);
    }

    public function anular(Request $request, PedidoVenta $pedido): RedirectResponse
    {
        $this->exigirTipo($pedido);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:255']], [], ['motivo' => 'motivo de anulación']);
        $this->servicio->anular($pedido, $datos['motivo']);

        return $this->ok("Pedido {$pedido->numero} anulado; se liberó la reserva.", $pedido);
    }

    public function pdf(Request $request, PedidoVenta $pedido, GeneradorPdf $pdf): RespuestaHttp
    {
        $this->exigirTipo($pedido);

        return $this->generarPdf($request, $pedido, $pdf);
    }
}
