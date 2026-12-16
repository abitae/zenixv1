<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Concerns\TotalesPorMoneda;
use App\Http\Controllers\Controller;
use App\Models\Compras\OrdenCompra;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Inventario\Almacen;
use App\Models\Terceros\Proveedor;
use App\Services\Compras\CompraService;
use App\Services\Compras\OrdenCompraService;
use App\Services\Compras\TrazabilidadCompras;
use App\Services\Pdf\GeneradorPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as RespuestaInertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Órdenes de compra: listado, generación desde un requerimiento adjudicado e impresión.
 */
class OrdenCompraController extends Controller
{
    use ExportaCsv;
    use RangoFechas;
    use TotalesPorMoneda;

    /** Órdenes de compra emitidas con su estado y avance de recepción. */
    public function index(Request $request): RespuestaInertia|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        // Búsqueda, proveedor, sucursal y fechas: se aplican al listado, a los contadores y a los totales
        $filtrada = fn (): Builder => OrdenCompra::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhere('observacion', 'like', "%{$q}%")
                ->orWhereHas('proveedor', fn (Builder $p) => $p
                    ->where('razon_social', 'like', "%{$q}%")
                    ->orWhere('numero_documento', 'like', "%{$q}%"))
                ->orWhereHas('solicitudCotizacion', fn (Builder $s) => $s->where('numero', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('proveedor_id')), fn (Builder $b) => $b->where('proveedor_id', $request->integer('proveedor_id')))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $b) => $b->where('almacen_id', $request->integer('almacen_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta))
            // Desde la bandeja: órdenes pendientes de recibir con la fecha de entrega ya pasada
            ->when($request->input('entrega') === 'vencida', fn (Builder $b) => $b
                ->whereIn('estado', ['APROBADA', 'PARCIAL'])
                ->whereDate('fecha_entrega', '<', now()->toDateString()));
        // POR_RECIBIR agrupa las aprobadas y las de recepción parcial
        $conEstado = fn (Builder $b): Builder => match (true) {
            $request->input('estado') === 'POR_RECIBIR' => $b->whereIn('estado', CompraService::ORDENES_PENDIENTES),
            $request->filled('estado') => $b->where('estado', $request->input('estado')),
            default => $b,
        };

        $query = $conEstado($filtrada())
            ->with([
                'proveedor:id,numero_documento,razon_social',
                'almacen:id,codigo,nombre',
                'moneda:id,codigo,simbolo',
                'solicitudCotizacion:id,numero',
                'usuario:id,name',
            ])
            ->withCount(['detalles', 'compras'])
            ->withSum('detalles as cantidad_total', 'cantidad')
            ->withSum('detalles as cantidad_recibida_total', 'cantidad_recibida');

        $sort = in_array($request->input('sort'), ['numero', 'fecha', 'fecha_entrega', 'total', 'estado'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderByDesc('id'), 'ordenes-compra', [
                'Número' => fn ($o) => $o->numero,
                'Fecha' => fn ($o) => self::fechaCsv($o->fecha),
                'Entrega' => fn ($o) => self::fechaCsv($o->fecha_entrega),
                'Proveedor' => fn ($o) => $o->proveedor?->razon_social,
                'RUC' => fn ($o) => $o->proveedor?->numero_documento,
                'Almacén' => fn ($o) => $o->almacen?->nombre,
                'Requerimiento' => fn ($o) => $o->solicitudCotizacion?->numero,
                'Moneda' => fn ($o) => $o->moneda?->codigo,
                'Total' => fn ($o) => $o->total,
                'Estado' => fn ($o) => self::textoCsv($o->estado),
                'Recibido %' => fn ($o) => (float) $o->cantidad_total > 0
                    ? round((float) $o->cantidad_recibida_total * 100 / (float) $o->cantidad_total, 1)
                    : 0,
                'Comprobantes' => fn ($o) => $o->compras_count,
            ]);
        }

        return Inertia::render('compras/ordenes/Index', [
            'registros' => $query->orderBy($sort, $dir)->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $request->input('estado', ''),
                'proveedor_id' => $request->input('proveedor_id', ''),
                'almacen_id' => $request->input('almacen_id', ''),
                'entrega' => $request->input('entrega') === 'vencida' ? 'vencida' : '',
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => $filtrada()->selectRaw('estado, count(*) as cantidad')->groupBy('estado')->pluck('cantidad', 'estado'),
            // Las anuladas no suman
            'totales' => $this->totalesPorMoneda($conEstado($filtrada())->where('ordenes_compra.estado', '!=', 'ANULADA'), ['total']),
            'proveedores' => Proveedor::query()->whereIn('id', OrdenCompra::query()->select('proveedor_id'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    public function show(OrdenCompra $orden, TrazabilidadCompras $trazabilidad): RespuestaInertia
    {
        $orden->load([
            'proveedor:id,numero_documento,razon_social,email,telefono',
            'almacen:id,codigo,nombre',
            'moneda:id,codigo,simbolo',
            'usuario:id,name',
            'aprobador:id,name',
            'solicitudCotizacion:id,numero,estado',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'compras' => fn ($q) => $q->orderBy('fecha_emision'),
            'recepciones' => fn ($q) => $q->withSum('detalles', 'cantidad')->withSum('detalles', 'cantidad_facturada')->orderBy('fecha')->orderBy('id'),
            'recepciones.almacen:id,nombre',
        ]);

        return Inertia::render('compras/ordenes/Detalle', [
            'orden' => $orden,
            'trazabilidad' => $trazabilidad->desdeOrden($orden),
        ]);
    }

    public function anular(Request $request, OrdenCompra $orden, OrdenCompraService $servicio): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:150']], [], ['motivo' => 'motivo']);

        $servicio->anular($orden, $datos['motivo'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden de compra {$orden->numero} anulada."]);

        return to_route('compras.ordenes_compra.show', $orden);
    }

    /** Genera una orden de compra por cada proveedor ganador del requerimiento. */
    public function generar(Request $request, SolicitudCotizacion $requerimiento, OrdenCompraService $servicio): RedirectResponse
    {
        $datos = $request->validate([
            'fecha' => ['required', 'date'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ], [], ['observacion' => 'observación']);

        $ordenes = $servicio->generarDesdeRequerimiento($requerimiento, $request->user(), $datos['fecha'], $datos['observacion'] ?? null);

        $cantidad = $ordenes->count();
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $cantidad === 1
                ? "Se generó la orden de compra {$ordenes->first()->numero}."
                : "Se generaron {$cantidad} órdenes de compra: {$ordenes->first()->numero} a {$ordenes->last()->numero}.",
        ]);

        return to_route('compras.requerimientos.show', [$requerimiento, 'pestana' => 'ordenes']);
    }

    /** PDF de la orden de compra (vista previa; ?descargar=1 para descargar). */
    public function pdf(Request $request, OrdenCompra $orden, GeneradorPdf $pdf): Response
    {
        $orden->load([
            'proveedor:id,numero_documento,razon_social,direccion,telefono,email',
            'almacen:id,codigo,nombre,direccion',
            'moneda:id,codigo,nombre,simbolo',
            'usuario:id,name',
            'aprobador:id,name',
            'solicitudCotizacion:id,numero',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
        ]);

        $contenido = $pdf->generar('pdf.orden-compra', ['oc' => $orden], "Orden de compra {$orden->numero}");

        return $pdf->respuesta($contenido, $orden->numero, $request->boolean('descargar'));
    }
}
