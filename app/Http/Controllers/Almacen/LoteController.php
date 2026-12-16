<?php

namespace App\Http\Controllers\Almacen;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Controller;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Services\Inventario\PendientesAlmacen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lotes y vencimientos: lotes con stock, por vencer, vencidos, en cuarentena o bloqueados, y cambio de estado.
 */
class LoteController extends Controller
{
    use ExportaCsv;

    public const PESTANAS = ['con_stock', 'por_vencer', 'vencidos', 'cuarentena', 'bloqueados', ''];

    /** Estados que se pueden asignar a mano (VENCIDO lo pone el sistema). */
    public const ESTADOS_MANUALES = ['LIBERADO', 'CUARENTENA', 'BLOQUEADO'];

    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        $almacenId = is_numeric($request->input('almacen_id')) ? $request->integer('almacen_id') : null;
        $pestana = in_array($request->input('estado'), self::PESTANAS, true) ? $request->input('estado') : 'con_stock';
        $hoy = now()->toDateString();
        $dias = PendientesAlmacen::diasAlerta();

        $conStock = fn (Builder $s) => $s->where('cantidad', '>', 0)->when($almacenId, fn ($w) => $w->where('almacen_id', $almacenId));
        $filtrada = fn (): Builder => Lote::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero_lote', 'like', "%{$q}%")
                ->orWhereHas('producto', fn (Builder $p) => $p->buscar($q))))
            ->when($almacenId, fn (Builder $b) => $b->whereHas('stock', $conStock));
        $conPestana = fn (Builder $b, string $p): Builder => match ($p) {
            'con_stock' => $b->whereHas('stock', $conStock),
            'por_vencer' => $b->whereHas('stock', $conStock)->whereDate('fecha_vencimiento', '>=', $hoy)->whereDate('fecha_vencimiento', '<=', now()->addDays($dias)->toDateString()),
            'vencidos' => $b->whereHas('stock', $conStock)->whereDate('fecha_vencimiento', '<', $hoy),
            'cuarentena' => $b->where('estado', 'CUARENTENA'),
            'bloqueados' => $b->where('estado', 'BLOQUEADO'),
            default => $b,
        };

        $query = $conPestana($filtrada(), $pestana)
            ->with([
                'producto:id,codigo,nombre,concentracion,laboratorio_id',
                'producto.laboratorio:id,nombre',
                'proveedor:id,razon_social',
                'actualizadoPor:id,name',
            ])
            ->withSum(['stock as stock' => $conStock], 'cantidad')
            ->withCount(['stock as almacenes_count' => $conStock]);

        $sort = in_array($request->input('sort'), ['numero_lote', 'fecha_vencimiento', 'stock'], true) ? $request->input('sort') : 'fecha_vencimiento';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $query->orderBy($sort, $dir)->orderBy('lotes.id');

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query, 'lotes', [
                'Lote' => fn ($l) => $l->numero_lote,
                'Código' => fn ($l) => $l->producto?->codigo,
                'Producto' => fn ($l) => trim("{$l->producto?->nombre} {$l->producto?->concentracion}"),
                'Laboratorio' => fn ($l) => $l->producto?->laboratorio?->nombre,
                'Vencimiento' => fn ($l) => self::fechaCsv($l->fecha_vencimiento),
                'Días para vencer' => fn ($l) => (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false),
                'Estado' => fn ($l) => self::textoCsv($l->estado),
                'Stock' => fn ($l) => (float) $l->stock,
                'Proveedor' => fn ($l) => $l->proveedor?->razon_social,
                'Motivo del estado' => fn ($l) => $l->motivo_estado,
            ]);
        }

        return Inertia::render('almacen/lotes/Index', [
            'registros' => $query->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $pestana,
                'almacen_id' => $request->input('almacen_id', ''),
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => collect(self::PESTANAS)->mapWithKeys(fn (string $p) => [$p => $conPestana($filtrada(), $p)->count()]),
            'diasAlerta' => $dias,
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    /** Pone el lote en cuarentena, lo bloquea o lo libera, dejando constancia de quién y por qué. */
    public function estado(Request $request, Lote $lote): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in(self::ESTADOS_MANUALES)],
            'motivo' => [Rule::requiredIf($request->input('estado') !== 'LIBERADO'), 'nullable', 'string', 'max:150'],
        ], [
            'motivo.required' => 'Indique el motivo de la cuarentena o el bloqueo.',
        ]);

        if ($lote->fecha_vencimiento->isPast() && ! $lote->fecha_vencimiento->isToday() && $datos['estado'] === 'LIBERADO') {
            throw ValidationException::withMessages(['estado' => "El lote {$lote->numero_lote} está vencido y no se puede liberar."]);
        }

        $lote->update([
            'estado' => $datos['estado'],
            'motivo_estado' => $datos['motivo'] ?? null,
            'estado_actualizado_por' => $request->user()->id,
            'estado_actualizado_at' => now(),
        ]);

        $etiqueta = ['LIBERADO' => 'liberado', 'CUARENTENA' => 'puesto en cuarentena', 'BLOQUEADO' => 'bloqueado'][$datos['estado']];
        Inertia::flash('toast', ['type' => 'success', 'message' => "Lote {$lote->numero_lote} {$etiqueta}."]);

        return back();
    }

    /**
     * Lotes con stock (del primero en vencer al último), por almacén. Filtros: almacen_id, producto_id, q, laboratorio_id;
     * disponibles=1 deja solo los que se pueden mover: liberados, no vencidos y con stock libre.
     */
    public function conStock(Request $request): JsonResponse
    {
        return response()->json(self::consultaConStock($request, 1000)->map(fn (StockLote $s) => [
            'lote_id' => $s->lote_id,
            'numero_lote' => $s->lote->numero_lote,
            'fecha_vencimiento' => $s->lote->fecha_vencimiento->toDateString(),
            'estado' => $s->lote->estado,
            'almacen_id' => $s->almacen_id,
            'almacen' => $s->almacen->nombre,
            'cantidad' => (float) $s->cantidad,
            'reservado' => (float) $s->cantidad_reservada,
            'disponible' => round((float) $s->cantidad - (float) $s->cantidad_reservada, 3),
            'costo_unitario' => (float) $s->costo_unitario,
            'producto' => [
                'id' => $s->producto->id,
                'codigo' => $s->producto->codigo,
                'nombre' => $s->producto->nombre,
                'concentracion' => $s->producto->concentracion,
                'laboratorio' => $s->producto->laboratorio?->nombre,
            ],
        ])->values());
    }

    /** @return Collection<int, StockLote> */
    public static function consultaConStock(Request $request, int $limite): Collection
    {
        $q = trim((string) $request->input('q', ''));

        return StockLote::query()
            ->where('stock_lotes.cantidad', '>', 0)
            ->join('productos', 'productos.id', '=', 'stock_lotes.producto_id')
            ->join('lotes', 'lotes.id', '=', 'stock_lotes.lote_id')
            ->when(is_numeric($request->input('almacen_id')), fn ($b) => $b->where('stock_lotes.almacen_id', $request->integer('almacen_id')))
            ->when(is_numeric($request->input('producto_id')), fn ($b) => $b->where('stock_lotes.producto_id', $request->integer('producto_id')))
            ->when(is_numeric($request->input('laboratorio_id')), fn ($b) => $b->where('productos.laboratorio_id', $request->integer('laboratorio_id')))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('productos.nombre', 'like', "%{$q}%")
                ->orWhere('productos.codigo', 'like', "%{$q}%")
                ->orWhere('lotes.numero_lote', 'like', "%{$q}%")))
            ->when($request->boolean('disponibles'), fn ($b) => $b
                ->where('lotes.estado', 'LIBERADO')
                ->whereDate('lotes.fecha_vencimiento', '>=', now()->toDateString())
                ->whereColumn('stock_lotes.cantidad', '>', 'stock_lotes.cantidad_reservada'))
            ->orderBy('productos.nombre')
            ->orderBy('lotes.fecha_vencimiento')
            ->orderBy('stock_lotes.almacen_id')
            ->limit($limite)
            ->with([
                'almacen:id,codigo,nombre',
                'lote:id,numero_lote,fecha_vencimiento,estado',
                'producto:id,codigo,nombre,concentracion,laboratorio_id',
                'producto.laboratorio:id,nombre',
            ])
            ->get(['stock_lotes.*']);
    }
}
