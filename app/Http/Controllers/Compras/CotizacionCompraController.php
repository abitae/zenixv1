<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Http\Requests\Compras\ReglasCotizacion;
use App\Models\Cotizaciones\CotizacionProveedor;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Models\Terceros\Proveedor;
use App\Services\Compras\CotizacionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cotizaciones recibidas de los proveedores: listado general, registro y adjudicación por producto.
 */
class CotizacionCompraController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    /** Requerimientos cuya adjudicación ya se decidió. */
    private const DECIDIDOS = [CotizacionService::ADJUDICADA, CotizacionService::CERRADA];

    public function __construct(private CotizacionService $servicio) {}

    /**
     * Todas las cotizaciones recibidas con su resultado:
     * EN_EVALUACION (el requerimiento aún no se adjudica), GANADORA (ganó al menos un producto),
     * NO_ADJUDICADA (no ganó ninguno) o ANULADA (el requerimiento se anuló).
     */
    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);
        $estado = in_array($request->input('estado'), ['EN_EVALUACION', 'GANADORA', 'NO_ADJUDICADA', 'ANULADA'], true) ? $request->input('estado') : '';

        // Búsqueda, proveedor y fechas: se aplican al listado y a los contadores de las pestañas
        $filtrada = fn (): Builder => CotizacionProveedor::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero_proveedor', 'like', "%{$q}%")
                ->orWhereHas('solicitud', fn (Builder $s) => $s->where('numero', 'like', "%{$q}%")->orWhere('observacion', 'like', "%{$q}%"))
                ->orWhereHas('proveedor', fn (Builder $p) => $p
                    ->where('razon_social', 'like', "%{$q}%")
                    ->orWhere('numero_documento', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('proveedor_id')), fn (Builder $b) => $b->where('proveedor_id', $request->integer('proveedor_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta));

        $query = $this->filtrarEstado($filtrada(), $estado)
            ->with([
                'solicitud:id,numero,fecha,estado,almacen_id,observacion',
                'solicitud.almacen:id,codigo,nombre',
                'proveedor:id,numero_documento,razon_social',
                'moneda:id,codigo,simbolo',
            ])
            ->withCount([
                'detalles as ofertados_count' => fn (Builder $d) => $d->where('disponible', true),
                'detalles as ganados_count' => fn (Builder $d) => $d->where('seleccionado', true),
            ])
            ->addSelect(['items_count' => DB::table('solicitud_cotizacion_detalles')
                ->selectRaw('count(*)')
                ->whereColumn('solicitud_cotizacion_detalles.solicitud_id', 'cotizaciones_proveedor.solicitud_id')]);

        $sort = in_array($request->input('sort'), ['fecha', 'valida_hasta', 'total'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderByDesc('id'), 'cotizaciones', [
                'Requerimiento' => fn ($c) => $c->solicitud?->numero,
                'Fecha' => fn ($c) => self::fechaCsv($c->fecha),
                'Proveedor' => fn ($c) => $c->proveedor?->razon_social,
                'RUC' => fn ($c) => $c->proveedor?->numero_documento,
                'N° cotización del proveedor' => fn ($c) => $c->numero_proveedor,
                'Moneda' => fn ($c) => $c->moneda?->codigo,
                'Total' => fn ($c) => $c->total,
                'Válida hasta' => fn ($c) => self::fechaCsv($c->valida_hasta),
                'Ítems ofertados' => fn ($c) => $c->ofertados_count.' de '.$c->items_count,
                'Ítems ganados' => fn ($c) => $c->ganados_count,
                'Resultado' => fn ($c) => self::textoCsv($this->resultado($c->solicitud->estado, (int) $c->getAttribute('ganados_count'))),
            ]);
        }

        $paginado = $query->orderBy($sort, $dir)->orderByDesc('id')->paginate($perPage)->withQueryString();
        $paginado->getCollection()->transform(function (CotizacionProveedor $c) {
            $c->setAttribute('resultado', $this->resultado($c->solicitud->estado, (int) $c->getAttribute('ganados_count')));

            return $c;
        });

        return Inertia::render('compras/cotizaciones/Index', [
            'registros' => $paginado,
            'filtros' => [
                'q' => $q,
                'estado' => $estado,
                'proveedor_id' => $request->input('proveedor_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => collect(['EN_EVALUACION', 'GANADORA', 'NO_ADJUDICADA', 'ANULADA'])
                ->mapWithKeys(fn (string $e) => [$e => $this->filtrarEstado($filtrada(), $e)->count()])
                ->put('', $filtrada()->count()),
            'proveedores' => Proveedor::query()->whereIn('id', CotizacionProveedor::query()->select('proveedor_id'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
        ]);
    }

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

    private function filtrarEstado(Builder $query, string $estado): Builder
    {
        $ganadora = fn (Builder $d) => $d->where('seleccionado', true);

        return match ($estado) {
            'EN_EVALUACION' => $query->whereHas('solicitud', fn (Builder $s) => $s->whereNotIn('estado', [...self::DECIDIDOS, CotizacionService::ANULADA])),
            'GANADORA' => $query->whereHas('solicitud', fn (Builder $s) => $s->whereIn('estado', self::DECIDIDOS))->whereHas('detalles', $ganadora),
            'NO_ADJUDICADA' => $query->whereHas('solicitud', fn (Builder $s) => $s->whereIn('estado', self::DECIDIDOS))->whereDoesntHave('detalles', $ganadora),
            'ANULADA' => $query->whereHas('solicitud', fn (Builder $s) => $s->where('estado', CotizacionService::ANULADA)),
            default => $query,
        };
    }

    private function resultado(string $estadoSolicitud, int $ganados): string
    {
        return match (true) {
            $estadoSolicitud === CotizacionService::ANULADA => 'ANULADA',
            in_array($estadoSolicitud, self::DECIDIDOS, true) => $ganados > 0 ? 'GANADORA' : 'NO_ADJUDICADA',
            default => 'EN_EVALUACION',
        };
    }

    private function ok(string $mensaje, SolicitudCotizacion $solicitud, string $pestana): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('compras.requerimientos.show', [$solicitud, 'pestana' => $pestana]);
    }
}
