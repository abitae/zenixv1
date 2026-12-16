<?php

namespace App\Http\Controllers\Almacen;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\StockLote;
use App\Models\Inventario\Transferencia;
use App\Services\Inventario\TransferenciaService;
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
 * Transferencias entre almacenes: borrador → en tránsito (despacho) → recibida.
 */
class TransferenciaController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    private const ESTADOS = ['BORRADOR', 'EN_TRANSITO', 'RECIBIDA', 'ANULADA'];

    public function __construct(private TransferenciaService $servicio) {}

    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        $filtrada = fn (): Builder => Transferencia::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhere('observacion', 'like', "%{$q}%")
                ->orWhereHas('detalles.producto', fn (Builder $p) => $p
                    ->where('nombre', 'like', "%{$q}%")
                    ->orWhere('codigo', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('origen_id')), fn (Builder $b) => $b->where('almacen_origen_id', $request->integer('origen_id')))
            ->when(is_numeric($request->input('destino_id')), fn (Builder $b) => $b->where('almacen_destino_id', $request->integer('destino_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta));
        $estado = in_array($request->input('estado'), ['', ...self::ESTADOS], true) ? $request->input('estado') : '';
        $conEstado = fn (Builder $b, string $e): Builder => $e === '' ? $b : $b->where('estado', $e);

        $query = $conEstado($filtrada(), $estado)
            ->with(['almacenOrigen:id,codigo,nombre', 'almacenDestino:id,codigo,nombre', 'usuario:id,name'])
            ->withCount('detalles')
            ->withSum('detalles as unidades', 'cantidad')
            ->withSum('detalles as recibidas', 'cantidad_recibida');

        $sort = in_array($request->input('sort'), ['numero', 'fecha'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $query->orderBy($sort, $dir)->orderByDesc('id');

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query, 'transferencias', [
                'Transferencia' => fn ($t) => $t->numero,
                'Fecha' => fn ($t) => self::fechaCsv($t->fecha),
                'Origen' => fn ($t) => $t->almacenOrigen?->nombre,
                'Destino' => fn ($t) => $t->almacenDestino?->nombre,
                'Líneas' => fn ($t) => $t->detalles_count,
                'Unidades enviadas' => fn ($t) => (float) $t->unidades,
                'Unidades recibidas' => fn ($t) => $t->estado === 'RECIBIDA' ? (float) $t->recibidas : null,
                'Estado' => fn ($t) => self::textoCsv($t->estado),
                'Usuario' => fn ($t) => $t->usuario?->name,
                'Observación' => fn ($t) => $t->observacion,
            ]);
        }

        return Inertia::render('almacen/transferencias/Index', [
            'registros' => $query->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $estado,
                'origen_id' => $request->input('origen_id', ''),
                'destino_id' => $request->input('destino_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => collect([...self::ESTADOS, ''])
                ->mapWithKeys(fn (string $e) => [$e => $conEstado($filtrada(), $e)->count()]),
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('almacen/transferencias/Formulario', [
            'transferencia' => null,
            'almacenes' => $this->almacenesActivos(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);
        $transferencia = $this->servicio->crear($datos, $request->user());

        if ($request->boolean('despachar')) {
            $this->servicio->despachar($transferencia, $request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} despachada; la mercadería salió del almacén de origen."]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} guardada como borrador."]);
        }

        return to_route('almacen.transferencias.show', $transferencia);
    }

    public function edit(Transferencia $transferencia): Response|RedirectResponse
    {
        if ($transferencia->estado !== 'BORRADOR') {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se puede editar una transferencia en borrador.']);

            return to_route('almacen.transferencias.show', $transferencia);
        }

        $transferencia->load([
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.lote:id,numero_lote,fecha_vencimiento,estado',
        ]);
        $stock = StockLote::query()
            ->where('almacen_id', $transferencia->almacen_origen_id)
            ->whereIn('lote_id', $transferencia->detalles->pluck('lote_id'))
            ->get()
            ->keyBy('lote_id');

        return Inertia::render('almacen/transferencias/Formulario', [
            'transferencia' => [
                'id' => $transferencia->id,
                'numero' => $transferencia->numero,
                'almacen_origen_id' => $transferencia->almacen_origen_id,
                'almacen_destino_id' => $transferencia->almacen_destino_id,
                'observacion' => $transferencia->observacion,
                'items' => $transferencia->detalles->map(fn ($d) => [
                    'producto_id' => $d->producto_id,
                    'lote_id' => $d->lote_id,
                    'cantidad' => (float) $d->cantidad,
                    'producto' => [
                        'id' => $d->producto->id,
                        'codigo' => $d->producto->codigo,
                        'nombre' => $d->producto->nombre,
                        'concentracion' => $d->producto->concentracion,
                        'laboratorio' => $d->producto->laboratorio?->nombre,
                    ],
                    'lotes' => [[
                        'lote_id' => $d->lote_id,
                        'numero_lote' => $d->lote->numero_lote,
                        'fecha_vencimiento' => $d->lote->fecha_vencimiento->toDateString(),
                        'estado' => $d->lote->estado,
                        'disponible' => $stock->has($d->lote_id)
                            ? (float) $stock[$d->lote_id]->cantidad - (float) $stock[$d->lote_id]->cantidad_reservada
                            : 0.0,
                    ]],
                ])->values(),
            ],
            'almacenes' => $this->almacenesActivos(),
        ]);
    }

    public function update(Request $request, Transferencia $transferencia): RedirectResponse
    {
        $datos = $this->validar($request);
        $this->servicio->actualizar($transferencia, $datos);

        if ($request->boolean('despachar')) {
            $this->servicio->despachar($transferencia, $request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} despachada; la mercadería salió del almacén de origen."]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} actualizada."]);
        }

        return to_route('almacen.transferencias.show', $transferencia);
    }

    public function show(Transferencia $transferencia): Response
    {
        $transferencia->load([
            'almacenOrigen:id,codigo,nombre',
            'almacenDestino:id,codigo,nombre',
            'usuario:id,name',
            'receptor:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.lote:id,numero_lote,fecha_vencimiento,estado',
        ]);

        return Inertia::render('almacen/transferencias/Detalle', ['transferencia' => $transferencia]);
    }

    public function despachar(Request $request, Transferencia $transferencia): RedirectResponse
    {
        $this->servicio->despachar($transferencia, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} despachada; la mercadería salió del almacén de origen."]);

        return to_route('almacen.transferencias.show', $transferencia);
    }

    public function recibir(Request $request, Transferencia $transferencia): RedirectResponse
    {
        $datos = $request->validate([
            'recibido' => ['nullable', 'array'],
            'recibido.*' => ['required', 'numeric', 'gte:0', 'max:9999999'],
            'observacion' => ['nullable', 'string', 'max:150'],
        ], [], ['recibido.*' => 'cantidad recibida', 'observacion' => 'observación']);

        $this->servicio->recibir($transferencia, $datos['recibido'] ?? [], $request->user(), $datos['observacion'] ?? null);

        $faltante = $transferencia->detalles()->get()->sum(fn ($d) => (float) $d->cantidad - (float) $d->cantidad_recibida);
        Inertia::flash('toast', $faltante > 0.0005
            ? ['type' => 'warning', 'message' => "Transferencia {$transferencia->numero} recibida con un faltante de ".(float) round($faltante, 3).' unidades.']
            : ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} recibida; la mercadería ya está en el almacén de destino."]);

        return to_route('almacen.transferencias.show', $transferencia);
    }

    public function anular(Request $request, Transferencia $transferencia): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:150']]);
        $enTransito = $transferencia->estado === 'EN_TRANSITO';
        $this->servicio->anular($transferencia, $request->user(), $datos['motivo'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Transferencia {$transferencia->numero} anulada"
            .($enTransito ? '; la mercadería volvió al almacén de origen.' : '.')]);

        return to_route('almacen.transferencias.show', $transferencia);
    }

    public function pdf(Request $request, Transferencia $transferencia, GeneradorPdf $pdf): RespuestaHttp
    {
        $transferencia->load([
            'almacenOrigen:id,codigo,nombre,direccion',
            'almacenDestino:id,codigo,nombre,direccion',
            'usuario:id,name',
            'receptor:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.lote:id,numero_lote,fecha_vencimiento',
        ]);

        $contenido = $pdf->generar('pdf.transferencia', ['transferencia' => $transferencia], "Transferencia {$transferencia->numero}");

        return $pdf->respuesta($contenido, $transferencia->numero, $request->boolean('descargar'));
    }

    /** @return array{almacen_origen_id: int, almacen_destino_id: int, observacion: ?string, items: list<array{lote_id: int, cantidad: float|string}>} */
    private function validar(Request $request): array
    {
        return $request->validate([
            'almacen_origen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'almacen_destino_id' => ['required', 'integer', 'different:almacen_origen_id', Rule::exists('almacenes', 'id')->where('activo', true)],
            'observacion' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.lote_id' => ['required', 'integer', 'distinct', Rule::exists('lotes', 'id')],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:9999999'],
        ], [
            'items.required' => 'Agregue al menos un producto a transferir.',
            'almacen_destino_id.different' => 'El almacén de destino debe ser distinto del de origen.',
            'items.*.lote_id.distinct' => 'El lote está repetido en otra línea.',
            'items.*.lote_id.required' => 'Elija el lote.',
        ], [
            'almacen_origen_id' => 'almacén de origen',
            'almacen_destino_id' => 'almacén de destino',
            'observacion' => 'observación',
            'items.*.lote_id' => 'lote',
            'items.*.cantidad' => 'cantidad',
        ]);
    }

    private function almacenesActivos()
    {
        return Almacen::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']);
    }
}
