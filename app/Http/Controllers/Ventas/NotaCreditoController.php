<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\Ventas\Venta;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Ventas\TrazabilidadVentas;
use App\Services\Ventas\VentaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Notas de crédito sobre comprobantes de venta: devolución (reingresa stock al costo de venta) o descuento
 * (solo importe). Reducen el saldo por cobrar del comprobante.
 */
class NotaCreditoController extends Controller
{
    public function __construct(private VentaService $servicio) {}

    public function index(Request $request, ComprobanteVentaController $comprobantes): Response|StreamedResponse
    {
        return $comprobantes->listar($request, true);
    }

    public function create(Request $request): Response
    {
        $venta = $request->filled('venta')
            ? Venta::query()->comprobantes()->where('estado', 'EMITIDA')->find($request->integer('venta'))
            : null;

        return Inertia::render('ventas/notas-credito/Formulario', [
            'venta' => $venta ? $this->ventaParaNota($venta) : null,
            'motivos' => collect(VentaService::MOTIVOS_NOTA)->map(fn ($l, $v) => ['value' => $v, 'label' => "{$v} · {$l}"])->values(),
            'devolucion' => VentaService::MOTIVOS_DEVOLUCION,
            'totales' => VentaService::MOTIVOS_TOTALES,
            'urlComprobantes' => route('ventas.selector.comprobantes', absolute: false),
        ]);
    }

    private function ventaParaNota(Venta $v): array
    {
        $v->load([
            'cliente:id,tipo_documento,numero_documento,razon_social',
            'moneda:id,codigo,simbolo',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre',
            'detalles.presentacion:id,nombre',
            'detalles.lote:id,numero_lote,fecha_vencimiento',
            'detalles.notas' => fn ($q) => $q->whereHas('venta', fn ($n) => $n->where('estado', 'EMITIDA')),
        ]);
        $acreditado = (float) $v->notasCredito()->where('estado', 'EMITIDA')->sum('total');

        return [
            ...$v->only(['id', 'tipo_comprobante', 'total', 'saldo']),
            'numero_completo' => $v->numero_completo,
            'fecha_emision' => $v->fecha_emision?->toDateString(),
            'cliente' => $v->cliente,
            'moneda' => $v->moneda,
            'por_acreditar' => round((float) $v->total - $acreditado, 2),
            'detalles' => $v->detalles->map(fn ($d) => [
                'id' => $d->id,
                'producto' => $d->producto?->nombre,
                'codigo' => $d->producto?->codigo,
                'presentacion' => $d->presentacion?->nombre,
                'lote' => $d->lote?->numero_lote,
                'vence' => $d->lote?->fecha_vencimiento?->toDateString(),
                'cantidad' => (float) $d->cantidad,
                'precio_unitario' => (float) $d->precio_unitario,
                'descuento' => (float) $d->descuento,
                'total' => (float) $d->total,
                'devuelto' => round((float) $d->notas->sum('cantidad'), 3),
                'acreditado' => round((float) $d->notas->sum('total'), 2),
            ]),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'venta_referencia_id' => ['required', 'integer', Rule::exists('ventas', 'id')],
            'motivo_nota' => ['required', Rule::in(array_keys(VentaService::MOTIVOS_NOTA))],
            'fecha_emision' => ['required', 'date', 'before_or_equal:today'],
            'observacion' => ['nullable', 'string', 'max:255'],
            'items' => [Rule::requiredIf(! in_array($request->input('motivo_nota'), VentaService::MOTIVOS_TOTALES, true)), 'array', 'max:300'],
            'items.*.venta_detalle_id' => ['required', 'integer', 'distinct'],
            'items.*.cantidad' => ['nullable', 'numeric', 'gte:0'],
            'items.*.monto' => ['nullable', 'numeric', 'gte:0'],
        ], [
            'items.required' => 'Indique las líneas que modifica la nota.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser futura.',
        ], [
            'venta_referencia_id' => 'comprobante',
            'motivo_nota' => 'motivo',
        ]);

        $nota = $this->servicio->notaCredito($datos, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Nota de crédito {$nota->numero_completo} emitida por ".number_format((float) $nota->total, 2).'.']);

        return to_route('ventas.notas_credito.show', $nota);
    }

    public function show(Request $request, Venta $nota, ComprobanteVentaController $comprobantes, TrazabilidadVentas $trazabilidad): Response
    {
        abort_unless($nota->tipo_comprobante === 'NOTA_CREDITO', 404);

        return Inertia::render('ventas/comprobantes/Detalle', $comprobantes->detalle($request, $nota, $trazabilidad));
    }

    public function anular(Request $request, Venta $nota): RedirectResponse
    {
        abort_unless($nota->tipo_comprobante === 'NOTA_CREDITO', 404);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:200']], [], ['motivo' => 'motivo de anulación']);
        $this->servicio->anular($nota, $request->user(), $datos['motivo']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Nota de crédito {$nota->numero_completo} anulada."]);

        return to_route('ventas.notas_credito.show', $nota);
    }

    public function pdf(Request $request, Venta $nota, GeneradorPdf $pdf): RespuestaHttp
    {
        abort_unless($nota->tipo_comprobante === 'NOTA_CREDITO', 404);

        return ComprobanteVentaController::imprimir($request, $nota, $pdf);
    }
}
