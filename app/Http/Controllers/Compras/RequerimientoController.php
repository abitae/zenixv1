<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\TipoCambio;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\StockLote;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Terceros\Proveedor;
use App\Services\Compras\CotizacionService;
use App\Services\Compras\TrazabilidadCompras;
use App\Services\Inventario\PendientesAlmacen;
use App\Services\Pdf\GeneradorPdf;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Requerimientos de compra (solicitudes de cotización a proveedores).
 */
class RequerimientoController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    public function __construct(private CotizacionService $servicio) {}

    public function index(Request $request): Response|StreamedResponse
    {
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        // Búsqueda, sucursal y fechas: se aplican al listado y a los contadores de las pestañas
        $filtrada = fn (): Builder => SolicitudCotizacion::query()
            ->when($request->filled('q'), fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('numero', 'like', '%'.$request->input('q').'%')
                ->orWhere('observacion', 'like', '%'.$request->input('q').'%')
                ->orWhereHas('detalles.producto', fn (Builder $p) => $p->buscar($request->input('q')))))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $q) => $q->where('almacen_id', $request->integer('almacen_id')))
            ->when($desde !== '', fn (Builder $q) => $q->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $q) => $q->whereDate('fecha', '<=', $hasta));

        $query = $filtrada()
            ->with(['almacen:id,codigo,nombre', 'usuario:id,name'])
            ->withCount([
                'detalles',
                'invitaciones',
                'cotizaciones',
                'detalles as adjudicados_count' => fn (Builder $q) => $q->whereHas('ofertaGanadora'),
            ])
            ->when($request->filled('estado'), fn (Builder $q) => $q->where('estado', $request->input('estado')));

        $sort = in_array($request->input('sort'), ['numero', 'fecha', 'fecha_limite', 'estado'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderByDesc('id'), 'requerimientos', [
                'Número' => fn ($r) => $r->numero,
                'Fecha' => fn ($r) => self::fechaCsv($r->fecha),
                'Fecha límite' => fn ($r) => self::fechaCsv($r->fecha_limite),
                'Almacén' => fn ($r) => $r->almacen?->nombre,
                'Estado' => fn ($r) => self::textoCsv($r->estado),
                'Ítems' => fn ($r) => $r->detalles_count,
                'Proveedores invitados' => fn ($r) => $r->invitaciones_count,
                'Cotizaciones recibidas' => fn ($r) => $r->cotizaciones_count,
                'Ítems adjudicados' => fn ($r) => $r->adjudicados_count,
                'Usuario' => fn ($r) => $r->usuario?->name,
                'Observación' => fn ($r) => $r->observacion,
            ]);
        }

        return Inertia::render('compras/requerimientos/Index', [
            'registros' => $query->orderBy($sort, $dir)->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $request->input('q', ''),
                'estado' => $request->input('estado', ''),
                'almacen_id' => $request->input('almacen_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => $filtrada()->selectRaw('estado, count(*) as cantidad')->groupBy('estado')->pluck('cantidad', 'estado'),
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('compras/requerimientos/Formulario', [
            'requerimiento' => null,
            ...$this->catalogos($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $solicitud = $this->servicio->guardarRequerimiento(null, $this->validar($request), $request->user());

        return $this->ok("Requerimiento {$solicitud->numero} registrado.", $solicitud);
    }

    public function show(SolicitudCotizacion $requerimiento, TrazabilidadCompras $trazabilidad): Response
    {
        $requerimiento->load([
            'almacen:id,codigo,nombre',
            'usuario:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id,stock_minimo',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.producto.presentaciones' => fn ($q) => $q->where('activo', true)->orderBy('factor'),
            'detalles.presentacion:id,nombre,factor',
            'invitaciones' => fn ($q) => $q->orderBy('id'),
            'invitaciones.proveedor:id,numero_documento,razon_social,email,telefono,moneda_id,dias_credito',
            'invitaciones.contacto:id,nombre,email,telefono',
            'cotizaciones' => fn ($q) => $q->orderBy('total'),
            'cotizaciones.proveedor:id,numero_documento,razon_social',
            'cotizaciones.moneda:id,codigo,simbolo',
            'cotizaciones.detalles',
        ]);

        $stock = StockLote::query()
            ->where('almacen_id', $requerimiento->almacen_id)
            ->whereIn('producto_id', $requerimiento->detalles->pluck('producto_id'))
            ->selectRaw('producto_id, sum(cantidad) as total')
            ->groupBy('producto_id')
            ->pluck('total', 'producto_id');

        // Enlace del portal para cada proveedor invitado (se crea al enviar; aquí se completa para invitaciones antiguas)
        $abierto = in_array($requerimiento->estado, [CotizacionService::ENVIADA, CotizacionService::EN_EVALUACION], true);
        $gestionaPortal = request()->user()->puede('compras.requerimientos.enviar');
        if ($abierto && $gestionaPortal) {
            $requerimiento->invitaciones->whereNull('token_respuesta')->each(fn ($i) => $i->asegurarToken()->save());
        }

        return Inertia::render('compras/requerimientos/Detalle', [
            'requerimiento' => [
                ...$requerimiento->toArray(),
                'invitaciones' => $requerimiento->invitaciones->map(fn ($i) => [
                    ...Arr::except($i->toArray(), ['token_respuesta']),
                    'enlace' => $gestionaPortal && $i->token_respuesta && $requerimiento->estado !== CotizacionService::BORRADOR
                        ? route('portal.cotizacion.show', $i->token_respuesta)
                        : null,
                ]),
                'detalles' => $requerimiento->detalles->map(fn ($d) => [
                    ...$d->toArray(),
                    'stock_almacen' => (float) ($stock[$d->producto_id] ?? 0),
                ]),
                'ordenes_count' => $requerimiento->ordenesCompra()->where('estado', '!=', 'ANULADA')->count(),
                'ordenes' => $requerimiento->ordenesCompra()
                    ->with(['proveedor:id,numero_documento,razon_social', 'moneda:id,codigo,simbolo'])
                    ->withCount('detalles')
                    ->orderBy('numero')
                    ->get(['id', 'numero', 'fecha', 'fecha_entrega', 'proveedor_id', 'moneda_id', 'condicion_pago', 'subtotal', 'igv', 'total', 'estado']),
            ],
            'trazabilidad' => $trazabilidad->desdeRequerimiento($requerimiento),
            'proveedores' => Proveedor::query()->where('activo', true)->orderBy('razon_social')
                ->get(['id', 'numero_documento', 'razon_social', 'moneda_id', 'dias_credito']),
            'monedas' => Moneda::query()->where('activo', true)->orderByDesc('es_base')->get(['id', 'codigo', 'simbolo', 'es_base']),
            'igv' => (float) (Empresa::actual()?->igv_porcentaje ?? 18),
            'tiposCambio' => Moneda::query()->where('es_base', false)->pluck('id')
                ->mapWithKeys(fn ($id) => [$id => TipoCambio::para($id, now()->toDateString())]),
        ]);
    }

    public function edit(Request $request, SolicitudCotizacion $requerimiento): Response|RedirectResponse
    {
        if (! in_array($requerimiento->estado, [CotizacionService::BORRADOR, CotizacionService::ENVIADA, CotizacionService::EN_EVALUACION], true)) {
            return $this->error('Este requerimiento ya no se puede editar.', $requerimiento);
        }

        $requerimiento->load([
            'detalles' => fn ($q) => $q->withCount('ofertas')->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.producto.presentaciones' => fn ($q) => $q->where('activo', true)->orderBy('factor'),
            'invitaciones',
        ]);
        $conCotizacion = $requerimiento->cotizaciones()->pluck('proveedor_id');

        return Inertia::render('compras/requerimientos/Formulario', [
            'requerimiento' => [
                ...$requerimiento->only(['id', 'numero', 'estado', 'almacen_id', 'observacion']),
                'fecha' => $requerimiento->fecha?->toDateString(),
                'fecha_limite' => $requerimiento->fecha_limite?->toDateString(),
                'items' => $requerimiento->detalles->map(fn ($d) => [
                    'id' => $d->id,
                    'producto_id' => $d->producto_id,
                    'producto_presentacion_id' => $d->producto_presentacion_id,
                    'cantidad' => (float) $d->cantidad,
                    'especificaciones' => $d->especificaciones,
                    'cotizado' => $d->ofertas_count > 0,
                    'producto' => $this->productoParaFormulario($d->producto),
                ]),
                'proveedores' => $requerimiento->invitaciones->map(fn ($i) => [
                    'proveedor_id' => $i->proveedor_id,
                    'proveedor_contacto_id' => $i->proveedor_contacto_id,
                    'cotizo' => $conCotizacion->contains($i->proveedor_id),
                ]),
            ],
            ...$this->catalogos($request),
        ]);
    }

    public function update(Request $request, SolicitudCotizacion $requerimiento): RedirectResponse
    {
        $this->servicio->guardarRequerimiento($requerimiento, $this->validar($request), $request->user());

        return $this->ok("Requerimiento {$requerimiento->numero} actualizado.", $requerimiento);
    }

    public function destroy(SolicitudCotizacion $requerimiento): RedirectResponse
    {
        if ($requerimiento->estado !== CotizacionService::BORRADOR) {
            return $this->error('Solo se eliminan requerimientos en borrador; los demás se anulan.', $requerimiento);
        }

        $requerimiento->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => "Requerimiento {$requerimiento->numero} eliminado."]);

        return to_route('compras.requerimientos.index');
    }

    public function enviar(SolicitudCotizacion $requerimiento): RedirectResponse
    {
        $this->servicio->enviar($requerimiento);

        return $this->ok('Requerimiento marcado como enviado a los proveedores.', $requerimiento);
    }

    public function anular(SolicitudCotizacion $requerimiento): RedirectResponse
    {
        $this->servicio->anular($requerimiento);

        return $this->ok("Requerimiento {$requerimiento->numero} anulado.", $requerimiento);
    }

    /** PDF de la solicitud de cotización (vista previa en el navegador; ?descargar=1 para descargar). */
    public function pdf(Request $request, SolicitudCotizacion $requerimiento, GeneradorPdf $pdf): RespuestaHttp
    {
        $requerimiento->load([
            'almacen:id,codigo,nombre,direccion',
            'usuario:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
        ]);

        $contenido = $pdf->generar('pdf.requerimiento', [
            'r' => $requerimiento,
        ], "Solicitud de cotización {$requerimiento->numero}");

        return $pdf->respuesta($contenido, $requerimiento->numero, $request->boolean('descargar'));
    }

    /**
     * Búsqueda de productos para agregarlos al requerimiento (JSON).
     * Con bajo_stock=1 devuelve los productos por debajo del mínimo en la sucursal (o en algún almacén, sin sucursal).
     */
    public function productos(Request $request): JsonResponse
    {
        $almacenId = $request->integer('almacen_id') ?: null;

        $query = Producto::query()->activos()
            ->with(['laboratorio:id,nombre', 'presentaciones' => fn ($q) => $q->where('activo', true)->orderBy('factor')])
            ->withSum(['stock as stock_almacen' => fn ($q) => $q->when($almacenId, fn ($s) => $s->where('almacen_id', $almacenId))], 'cantidad');

        if ($request->boolean('bajo_stock')) {
            // El mínimo es por almacén: sin sucursal elegida, basta con que algún almacén activo esté por debajo
            $query->where('stock_minimo', '>', 0)
                ->whereRaw(PendientesAlmacen::fueraDeNivel('stock_minimo', '>', $almacenId).' > 0')
                ->orderBy('nombre')
                ->limit(100);
        } else {
            $query->buscar(trim((string) $request->input('q')))->orderBy('nombre')->limit(20);
        }

        return response()->json($query->get()->map(fn (Producto $p) => [
            ...$this->productoParaFormulario($p),
            'stock_almacen' => (float) ($p->stock_almacen ?? 0),
            'stock_minimo' => (float) $p->stock_minimo,
        ]));
    }

    /** Proveedores que suelen vender los productos indicados (para sugerir a quién invitar). */
    public function proveedoresSugeridos(Request $request): JsonResponse
    {
        $productos = collect($request->input('productos', []))->map(fn ($id) => (int) $id)->filter()->take(200);

        return response()->json(
            Proveedor::query()->where('activo', true)
                ->whereHas('proveedorProductos', fn ($q) => $q->whereIn('producto_id', $productos))
                ->withCount(['proveedorProductos as coincidencias' => fn ($q) => $q->whereIn('producto_id', $productos)])
                ->orderByDesc('coincidencias')
                ->limit(15)
                ->get(['id', 'razon_social'])
                ->map(fn ($p) => ['id' => $p->id, 'razon_social' => $p->razon_social, 'coincidencias' => $p->coincidencias]),
        );
    }

    /* ---------------------------------------------------------------- */

    private function validar(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date'],
            'fecha_limite' => ['nullable', 'date', 'after_or_equal:fecha'],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')],
            'observacion' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.producto_id' => ['required', 'integer', 'distinct', Rule::exists('productos', 'id')],
            'items.*.producto_presentacion_id' => ['required', 'integer', function (string $attr, mixed $valor, Closure $fail) use ($request) {
                $indice = explode('.', $attr)[1];
                $productoId = $request->input("items.{$indice}.producto_id");
                if (! ProductoPresentacion::query()->whereKey($valor)->where('producto_id', $productoId)->exists()) {
                    $fail('La presentación no corresponde al producto.');
                }
            }],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.especificaciones' => ['nullable', 'string', 'max:255'],
            'proveedores' => ['array'],
            'proveedores.*.proveedor_id' => ['required', 'integer', 'distinct', Rule::exists('proveedores', 'id')],
            'proveedores.*.proveedor_contacto_id' => ['nullable', 'integer', Rule::exists('proveedor_contactos', 'id')],
        ], [
            'items.required' => 'Agregue al menos un producto al requerimiento.',
            'items.*.producto_id.distinct' => 'El producto está repetido.',
            'proveedores.*.proveedor_id.distinct' => 'El proveedor está repetido.',
        ], [
            'fecha_limite' => 'fecha límite',
            'almacen_id' => 'sucursal de destino',
            'observacion' => 'observación',
            'items.*.cantidad' => 'cantidad',
            'items.*.producto_presentacion_id' => 'presentación',
            'items.*.especificaciones' => 'especificaciones',
        ]);
    }

    private function catalogos(Request $request): array
    {
        return [
            'almacenes' => Almacen::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'es_principal']),
            'proveedores' => Proveedor::query()->where('activo', true)
                ->with('contactos:id,proveedor_id,nombre,email,principal')
                ->orderBy('razon_social')
                ->get(['id', 'numero_documento', 'razon_social', 'email']),
            'almacenDefecto' => $request->user()->almacen_defecto_id
                ?? Almacen::query()->where('es_principal', true)->value('id'),
        ];
    }

    private function productoParaFormulario(Producto $p): array
    {
        return [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => $p->nombre,
            'concentracion' => $p->concentracion,
            'laboratorio' => $p->laboratorio?->nombre,
            'presentaciones' => $p->presentaciones->map(fn ($x) => [
                'id' => $x->id,
                'nombre' => $x->nombre,
                'factor' => (float) $x->factor,
                'es_compra' => (bool) $x->es_compra,
            ])->values(),
        ];
    }

    private function ok(string $mensaje, SolicitudCotizacion $solicitud): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('compras.requerimientos.show', $solicitud);
    }

    private function error(string $mensaje, SolicitudCotizacion $solicitud): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

        return to_route('compras.requerimientos.show', $solicitud);
    }
}
