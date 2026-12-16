<?php

namespace App\Http\Controllers\Almacen;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Models\Inventario\AjusteInventario;
use App\Models\Inventario\Almacen;
use App\Models\Productos\Laboratorio;
use App\Services\Inventario\AjusteService;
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
 * Ajustes de inventario (mermas, vencidos, inventario inicial y físico): se registran y otra persona los aprueba.
 */
class AjusteController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    private const ESTADOS = ['BORRADOR', 'APROBADO', 'ANULADO'];

    public function __construct(private AjusteService $servicio) {}

    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);
        $motivo = in_array($request->input('motivo'), AjusteService::MOTIVOS, true) ? $request->input('motivo') : '';

        $filtrada = fn (): Builder => AjusteInventario::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhere('observacion', 'like', "%{$q}%")
                ->orWhereHas('detalles.producto', fn (Builder $p) => $p
                    ->where('nombre', 'like', "%{$q}%")
                    ->orWhere('codigo', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $b) => $b->where('almacen_id', $request->integer('almacen_id')))
            ->when($motivo !== '', fn (Builder $b) => $b->where('motivo', $motivo))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta));
        $estado = in_array($request->input('estado'), ['', ...self::ESTADOS], true) ? $request->input('estado') : '';
        $conEstado = fn (Builder $b, string $e): Builder => $e === '' ? $b : $b->where('estado', $e);

        $query = $conEstado($filtrada(), $estado)
            ->with(['almacen:id,codigo,nombre', 'usuario:id,name', 'aprobador:id,name'])
            ->withCount('detalles')
            ->selectRaw('ajustes_inventario.*')
            ->selectSub(fn ($s) => $s->from('ajuste_detalles')->whereColumn('ajuste_id', 'ajustes_inventario.id')
                ->selectRaw('coalesce(sum(case when diferencia > 0 then diferencia else 0 end), 0)'), 'entradas')
            ->selectSub(fn ($s) => $s->from('ajuste_detalles')->whereColumn('ajuste_id', 'ajustes_inventario.id')
                ->selectRaw('coalesce(sum(case when diferencia < 0 then -diferencia else 0 end), 0)'), 'salidas')
            ->selectSub(fn ($s) => $s->from('ajuste_detalles')->whereColumn('ajuste_id', 'ajustes_inventario.id')
                ->selectRaw('coalesce(sum(diferencia * costo_unitario), 0)'), 'valor');

        $sort = in_array($request->input('sort'), ['numero', 'fecha'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $query->orderBy($sort, $dir)->orderByDesc('id');

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query, 'ajustes', [
                'Ajuste' => fn ($a) => $a->numero,
                'Fecha' => fn ($a) => self::fechaCsv($a->fecha),
                'Almacén' => fn ($a) => $a->almacen?->nombre,
                'Motivo' => fn ($a) => self::textoCsv($a->motivo),
                'Líneas' => fn ($a) => $a->detalles_count,
                'Unidades que ingresan' => fn ($a) => (float) $a->entradas,
                'Unidades que salen' => fn ($a) => (float) $a->salidas,
                'Valor (S/)' => fn ($a) => round((float) $a->valor, 2),
                'Estado' => fn ($a) => self::textoCsv($a->estado),
                'Registrado por' => fn ($a) => $a->usuario?->name,
                'Aprobado por' => fn ($a) => $a->aprobador?->name,
                'Observación' => fn ($a) => $a->observacion,
            ]);
        }

        return Inertia::render('almacen/ajustes/Index', [
            'registros' => $query->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $estado,
                'almacen_id' => $request->input('almacen_id', ''),
                'motivo' => $motivo,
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

    public function create(Request $request): Response
    {
        $motivo = in_array($request->input('motivo'), AjusteService::MOTIVOS, true) ? $request->input('motivo') : 'MERMA';

        return Inertia::render('almacen/ajustes/Formulario', [
            'motivoInicial' => $motivo,
            'almacenes' => Almacen::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'laboratorios' => Laboratorio::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $esFisico = $request->input('motivo') === 'INVENTARIO_FISICO';
        $datos = $request->validate([
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)],
            'motivo' => ['required', Rule::in(AjusteService::MOTIVOS)],
            'observacion' => [Rule::requiredIf($request->input('motivo') === 'OTRO'), 'nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.lote_id' => ['nullable', 'integer', Rule::exists('lotes', 'id')],
            'items.*.producto_id' => ['nullable', 'required_without:items.*.lote_id', 'integer', Rule::exists('productos', 'id')],
            'items.*.numero_lote' => ['nullable', 'required_without:items.*.lote_id', 'string', 'max:50'],
            'items.*.fecha_vencimiento' => ['nullable', 'required_without:items.*.lote_id', 'date'],
            'items.*.diferencia' => [$esFisico ? 'nullable' : 'required', 'numeric', 'between:-9999999,9999999'],
            'items.*.cantidad_fisica' => [$esFisico ? 'required' : 'nullable', 'numeric', 'gte:0', 'max:9999999'],
            'items.*.costo_unitario' => ['nullable', 'numeric', 'gte:0', 'max:9999999'],
        ], [
            'items.required' => 'Agregue al menos un lote al ajuste.',
            'observacion.required' => 'Explique el motivo del ajuste.',
        ], [
            'almacen_id' => 'almacén',
            'observacion' => 'observación',
            'items.*.lote_id' => 'lote',
            'items.*.producto_id' => 'producto',
            'items.*.numero_lote' => 'lote',
            'items.*.fecha_vencimiento' => 'vencimiento',
            'items.*.diferencia' => 'cantidad',
            'items.*.cantidad_fisica' => 'cantidad contada',
            'items.*.costo_unitario' => 'costo unitario',
        ]);

        $ajuste = $this->servicio->crear($datos, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Ajuste {$ajuste->numero} registrado; otra persona debe aprobarlo para que mueva el stock."]);

        return to_route('almacen.ajustes.show', $ajuste);
    }

    public function show(AjusteInventario $ajuste): Response
    {
        $ajuste->load([
            'almacen:id,codigo,nombre',
            'usuario:id,name',
            'aprobador:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.lote:id,numero_lote,fecha_vencimiento,estado',
        ]);

        return Inertia::render('almacen/ajustes/Detalle', ['ajuste' => $ajuste]);
    }

    public function aprobar(Request $request, AjusteInventario $ajuste): RedirectResponse
    {
        $this->servicio->aprobar($ajuste, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Ajuste {$ajuste->numero} aprobado; el stock del almacén ya se actualizó."]);

        return to_route('almacen.ajustes.show', $ajuste);
    }

    public function anular(Request $request, AjusteInventario $ajuste): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:150']]);
        $this->servicio->anular($ajuste, $datos['motivo'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Ajuste {$ajuste->numero} anulado."]);

        return to_route('almacen.ajustes.show', $ajuste);
    }

    public function pdf(Request $request, AjusteInventario $ajuste, GeneradorPdf $pdf): RespuestaHttp
    {
        $ajuste->load([
            'almacen:id,codigo,nombre,direccion',
            'usuario:id,name',
            'aprobador:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.lote:id,numero_lote,fecha_vencimiento',
        ]);

        $contenido = $pdf->generar('pdf.ajuste', ['ajuste' => $ajuste], "Acta de ajuste {$ajuste->numero}");

        return $pdf->respuesta($contenido, $ajuste->numero, $request->boolean('descargar'));
    }

    /** Hoja de conteo para el inventario físico: lotes con stock y una columna en blanco para anotar lo contado. */
    public function hojaConteo(Request $request, GeneradorPdf $pdf): RespuestaHttp
    {
        $request->validate(['almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')]]);
        $almacen = Almacen::query()->findOrFail($request->integer('almacen_id'));
        $lotes = LoteController::consultaConStock($request, 5000);

        $contenido = $pdf->generar('pdf.hoja-conteo', [
            'almacen' => $almacen,
            'lotes' => $lotes,
            'conSistema' => $request->boolean('con_sistema'),
            'laboratorio' => is_numeric($request->input('laboratorio_id')) ? Laboratorio::query()->find($request->integer('laboratorio_id'))?->nombre : null,
        ], "Hoja de conteo {$almacen->nombre}");

        return $pdf->respuesta($contenido, 'hoja-conteo-'.$almacen->codigo, $request->boolean('descargar'));
    }
}
