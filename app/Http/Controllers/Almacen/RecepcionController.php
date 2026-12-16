<?php

namespace App\Http\Controllers\Almacen;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Empresa;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Recepcion;
use App\Models\Terceros\Proveedor;
use App\Services\Compras\CompraService;
use App\Services\Compras\TrazabilidadCompras;
use App\Services\Inventario\RecepcionService;
use App\Services\Pdf\GeneradorPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Recepción de mercadería (notas de ingreso): el almacén recibe las órdenes de compra y el stock entra en ese momento.
 */
class RecepcionController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    public function __construct(private RecepcionService $servicio) {}

    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        $filtrada = fn (): Builder => Recepcion::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhere('guia_remision', 'like', "%{$q}%")
                ->orWhereHas('ordenCompra', fn (Builder $o) => $o->where('numero', 'like', "%{$q}%"))
                ->orWhereHas('proveedor', fn (Builder $p) => $p
                    ->where('razon_social', 'like', "%{$q}%")
                    ->orWhere('numero_documento', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('proveedor_id')), fn (Builder $b) => $b->where('proveedor_id', $request->integer('proveedor_id')))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $b) => $b->where('almacen_id', $request->integer('almacen_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta));
        // Pestañas: por facturar (vigentes sin facturar por completo), facturadas y anuladas
        $estado = in_array($request->input('estado'), ['', 'POR_FACTURAR', 'FACTURADA', 'ANULADA'], true) ? $request->input('estado') : '';
        $conEstado = fn (Builder $b, string $e): Builder => match ($e) {
            'POR_FACTURAR' => $b->where('estado', 'REGISTRADA')->where('estado_facturacion', '!=', 'FACTURADA'),
            'FACTURADA' => $b->where('estado', 'REGISTRADA')->where('estado_facturacion', 'FACTURADA'),
            'ANULADA' => $b->where('estado', 'ANULADA'),
            default => $b,
        };

        $query = $conEstado($filtrada(), $estado)
            ->with([
                'proveedor:id,numero_documento,razon_social',
                'almacen:id,codigo,nombre',
                'ordenCompra:id,numero',
                'usuario:id,name',
            ])
            ->withCount('detalles')
            ->withSum('detalles as unidades', 'cantidad_unidades');

        $sort = in_array($request->input('sort'), ['numero', 'fecha'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $query->orderBy($sort, $dir)->orderByDesc('id');

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query, 'recepciones', [
                'Nota de ingreso' => fn ($r) => $r->numero,
                'Fecha' => fn ($r) => self::fechaCsv($r->fecha),
                'Orden de compra' => fn ($r) => $r->ordenCompra?->numero,
                'Proveedor' => fn ($r) => $r->proveedor?->razon_social,
                'RUC' => fn ($r) => $r->proveedor?->numero_documento,
                'Guía de remisión' => fn ($r) => $r->guia_remision,
                'Almacén' => fn ($r) => $r->almacen?->nombre,
                'Líneas' => fn ($r) => $r->detalles_count,
                'Unidades' => fn ($r) => (float) $r->unidades,
                'Estado' => fn ($r) => self::textoCsv($r->estado),
                'Facturación' => fn ($r) => self::textoCsv($r->estado_facturacion),
                'Usuario' => fn ($r) => $r->usuario?->name,
            ]);
        }

        return Inertia::render('almacen/recepciones/Index', [
            'registros' => $query->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $estado,
                'proveedor_id' => $request->input('proveedor_id', ''),
                'almacen_id' => $request->input('almacen_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => collect(['POR_FACTURAR', 'FACTURADA', 'ANULADA', ''])
                ->mapWithKeys(fn (string $e) => [$e => $conEstado($filtrada(), $e)->count()]),
            'ordenesPorRecibir' => OrdenCompra::query()->whereIn('estado', CompraService::ORDENES_PENDIENTES)->count(),
            'proveedores' => Proveedor::query()->whereIn('id', Recepcion::query()->select('proveedor_id'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    public function create(Request $request): Response
    {
        $orden = $request->integer('orden') ? $this->ordenParaRecibir($request->integer('orden')) : null;

        return Inertia::render('almacen/recepciones/Formulario', [
            'orden' => $orden,
            'urlOrdenes' => route('almacen.recepciones.ordenes'),
            'almacenes' => Almacen::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'diasAlertaVencimiento' => (int) (Empresa::actual()?->dias_alerta_vencimiento ?? 90),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'orden_compra_id' => ['required', 'integer', Rule::exists('ordenes_compra', 'id')],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'guia_remision' => ['nullable', 'string', 'max:30'],
            'observacion' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.orden_compra_detalle_id' => ['required', 'integer'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.bonificacion' => ['nullable', 'numeric', 'gte:0', 'max:9999999'],
            'items.*.numero_lote' => ['required', 'string', 'max:50'],
            'items.*.fecha_vencimiento' => ['required', 'date', 'after:fecha'],
        ], [
            'items.required' => 'Indique al menos un producto recibido.',
            'fecha.before_or_equal' => 'La fecha de recepción no puede ser futura.',
            'items.*.fecha_vencimiento.after' => 'El vencimiento debe ser posterior a la recepción.',
        ], [
            'orden_compra_id' => 'orden de compra',
            'almacen_id' => 'almacén',
            'fecha' => 'fecha de recepción',
            'guia_remision' => 'guía de remisión',
            'observacion' => 'observación',
            'items.*.cantidad' => 'cantidad',
            'items.*.bonificacion' => 'bonificación',
            'items.*.numero_lote' => 'lote',
            'items.*.fecha_vencimiento' => 'vencimiento',
        ]);

        $recepcion = $this->servicio->registrar($datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Nota de ingreso {$recepcion->numero} registrada; la mercadería ya está en el almacén."]);

        return to_route('almacen.recepciones.show', $recepcion);
    }

    public function show(Recepcion $recepcion, TrazabilidadCompras $trazabilidad): Response
    {
        $recepcion->load([
            'proveedor:id,numero_documento,razon_social',
            'almacen:id,codigo,nombre',
            'ordenCompra:id,numero,estado,moneda_id',
            'ordenCompra.moneda:id,codigo,simbolo',
            'usuario:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'detalles.lote:id,numero_lote,fecha_vencimiento,estado',
        ]);

        return Inertia::render('almacen/recepciones/Detalle', [
            'recepcion' => $recepcion,
            'trazabilidad' => $trazabilidad->desdeOrden($recepcion->ordenCompra),
        ]);
    }

    public function anular(Request $request, Recepcion $recepcion): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:150']]);
        $this->servicio->anular($recepcion, $request->user(), $datos['motivo'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Nota de ingreso {$recepcion->numero} anulada; se retiró la mercadería del almacén."]);

        return to_route('almacen.recepciones.show', $recepcion);
    }

    public function pdf(Request $request, Recepcion $recepcion, GeneradorPdf $pdf): RespuestaHttp
    {
        $recepcion->load([
            'proveedor:id,numero_documento,razon_social,direccion',
            'almacen:id,codigo,nombre,direccion',
            'ordenCompra:id,numero',
            'usuario:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'detalles.lote:id,numero_lote,fecha_vencimiento',
        ]);

        $contenido = $pdf->generar('pdf.nota-ingreso', ['recepcion' => $recepcion], "Nota de ingreso {$recepcion->numero}");

        return $pdf->respuesta($contenido, $recepcion->numero, $request->boolean('descargar'));
    }

    /** Orden con sus líneas pendientes de recibir, para precargar el formulario. */
    private function ordenParaRecibir(int $id): ?array
    {
        $orden = OrdenCompra::query()
            ->whereIn('estado', CompraService::ORDENES_PENDIENTES)
            ->with([
                'proveedor:id,numero_documento,razon_social',
                'detalles' => fn ($q) => $q->orderBy('id'),
                'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
                'detalles.producto.laboratorio:id,nombre',
                'detalles.presentacion:id,nombre,factor',
            ])
            ->find($id);

        if (! $orden) {
            return null;
        }

        return [
            'id' => $orden->id,
            'numero' => $orden->numero,
            'fecha_entrega' => $orden->fecha_entrega?->toDateString(),
            'almacen_id' => $orden->almacen_id,
            'proveedor' => $orden->proveedor->only(['id', 'numero_documento', 'razon_social']),
            'items' => $orden->detalles
                ->map(fn ($d) => ['d' => $d, 'pendiente' => round((float) $d->cantidad - (float) $d->cantidad_recibida, 3)])
                ->filter(fn ($x) => $x['pendiente'] > 0)
                ->map(fn ($x) => [
                    'orden_compra_detalle_id' => $x['d']->id,
                    'producto_id' => $x['d']->producto_id,
                    'cantidad' => $x['pendiente'],
                    'pendiente' => $x['pendiente'],
                    'pedido' => (float) $x['d']->cantidad,
                    'bonificacion' => 0,
                    'numero_lote' => '',
                    'fecha_vencimiento' => '',
                    'presentacion' => $x['d']->presentacion?->nombre,
                    'factor' => (float) ($x['d']->presentacion?->factor ?? 1),
                    'producto' => [
                        'id' => $x['d']->producto->id,
                        'codigo' => $x['d']->producto->codigo,
                        'nombre' => $x['d']->producto->nombre,
                        'concentracion' => $x['d']->producto->concentracion,
                        'laboratorio' => $x['d']->producto->laboratorio?->nombre,
                    ],
                ])
                ->values(),
        ];
    }
}
