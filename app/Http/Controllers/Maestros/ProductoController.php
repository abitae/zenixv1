<?php

namespace App\Http\Controllers\Maestros;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\StockLote;
use App\Models\Productos\Categoria;
use App\Models\Productos\FormaFarmaceutica;
use App\Models\Productos\Laboratorio;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use App\Services\Inventario\ConsultaStock;
use App\Services\Inventario\EnlaceDocumento;
use App\Services\Inventario\PendientesAlmacen;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Productos: catálogo (datos, presentaciones y precios) y existencias en una sola vista, más la ficha de cada producto.
 */
class ProductoController extends CatalogoController
{
    use ExportaCsv;

    protected string $modelo = Producto::class;

    protected string $vista = 'almacen/productos/Index';

    protected string $etiqueta = 'Producto';

    protected array $buscables = ['codigo', 'nombre', 'principio_activo', 'codigo_digemid', 'registro_sanitario'];

    protected array $filtrosExtra = ['categoria_id', 'laboratorio_id', 'condicion_venta'];

    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        $almacenId = is_numeric($request->input('almacen_id')) ? $request->integer('almacen_id') : null;
        $stock = in_array($request->input('stock'), ConsultaStock::ESTADOS, true) ? $request->input('stock') : '';
        $consulta = app(ConsultaStock::class);

        $filtrada = function () use ($request, $q): Builder {
            $query = Producto::query()
                ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => collect($this->buscables)
                    ->each(fn (string $c) => $w->orWhere("productos.{$c}", 'like', "%{$q}%"))))
                ->when(in_array($request->input('estado'), ['activos', 'inactivos'], true),
                    fn (Builder $b) => $b->where('productos.activo', $request->input('estado') === 'activos'));
            $this->filtrar($query, $request);

            return $query;
        };

        $query = $consulta->conEstado($filtrada(), $stock, $almacenId)
            ->select('productos.*')
            ->with([
                'categoria:id,nombre',
                'laboratorio:id,nombre',
                'formaFarmaceutica:id,nombre',
                'unidadMinima:id,codigo,nombre',
                'presentaciones:id,producto_id,unidad_medida_id,nombre,factor,codigo_barras,precio_venta,es_compra,es_venta,activo',
            ]);
        $consulta->columnas($query, $almacenId);

        $sort = in_array($request->input('sort'), ['codigo', 'nombre', 'stock', 'valorizado', 'proximo_vencimiento'], true) ? $request->input('sort') : 'nombre';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $query->orderBy($sort, $dir)->orderBy('productos.id');

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query, 'productos', [
                'Código' => fn ($p) => $p->codigo,
                'Producto' => fn ($p) => trim("{$p->nombre} {$p->concentracion}"),
                'Principio activo' => fn ($p) => $p->principio_activo,
                'Laboratorio' => fn ($p) => $p->laboratorio?->nombre,
                'Categoría' => fn ($p) => $p->categoria?->nombre,
                'Condición de venta' => fn ($p) => self::textoCsv($p->condicion_venta),
                'Precio de venta' => fn ($p) => ($v = $p->presentaciones->firstWhere('es_venta', true) ?? $p->presentaciones->first()) ? (float) $v->precio_venta : '',
                'Stock' => fn ($p) => (float) $p->stock,
                'Reservado' => fn ($p) => (float) $p->reservado,
                'Disponible' => fn ($p) => (float) $p->disponible,
                'Mínimo' => fn ($p) => (float) $p->stock_minimo,
                'Máximo' => fn ($p) => $p->stock_maximo !== null ? (float) $p->stock_maximo : '',
                'Valorizado' => fn ($p) => round((float) $p->valorizado, 2),
                'Próximo vencimiento' => fn ($p) => self::fechaCsv($p->proximo_vencimiento),
                'Activo' => fn ($p) => $p->activo ? 'Sí' : 'No',
            ]);
        }

        return Inertia::render($this->vista, [
            'registros' => $query->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $request->input('estado', ''),
                'stock' => $stock,
                'almacen_id' => $request->input('almacen_id', ''),
                'categoria_id' => $request->input('categoria_id', ''),
                'laboratorio_id' => $request->input('laboratorio_id', ''),
                'condicion_venta' => $request->input('condicion_venta', ''),
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => collect(ConsultaStock::ESTADOS)->mapWithKeys(fn (string $e) => [$e => $consulta->conEstado($filtrada(), $e, $almacenId)->count()]),
            'valorizado' => $consulta->valorizado($consulta->conEstado($filtrada(), $stock, $almacenId), $almacenId),
            'diasAlerta' => PendientesAlmacen::diasAlerta(),
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            ...$this->props($request),
        ]);
    }

    /** Ficha del producto: datos, presentaciones, stock por almacén, lotes (FEFO) y últimos movimientos. */
    public function show(Request $request, int $id): Response
    {
        $producto = Producto::query()
            ->with([
                'categoria:id,nombre',
                'laboratorio:id,nombre',
                'formaFarmaceutica:id,nombre',
                'unidadMinima:id,codigo,nombre',
                'presentaciones' => fn ($p) => $p->orderBy('factor'),
            ])
            ->findOrFail($id);

        $stock = StockLote::query()->where('producto_id', $producto->id)->get();
        $disponibles = app(ConsultaStock::class)->disponibles()
            ->where('stock_lotes.producto_id', $producto->id)
            ->addSelect('stock_lotes.almacen_id')
            ->groupBy('stock_lotes.almacen_id')
            ->toBase()->get()->pluck('disponible', 'almacen_id');
        $almacenes = Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'activo'])
            ->map(function (Almacen $a) use ($stock, $producto, $disponibles) {
                $s = $stock->where('almacen_id', $a->id);
                $cantidad = (float) $s->sum('cantidad');

                return [
                    'id' => $a->id,
                    'codigo' => $a->codigo,
                    'nombre' => $a->nombre,
                    'activo' => (bool) $a->activo,
                    'cantidad' => $cantidad,
                    'disponible' => (float) $disponibles->get($a->id, 0),
                    'reservado' => (float) $s->sum('cantidad_reservada'),
                    'valorizado' => round($s->sum(fn ($x) => (float) $x->cantidad * (float) $x->costo_unitario), 2),
                    'nivel' => match (true) {
                        (float) $producto->stock_minimo > 0 && $cantidad < (float) $producto->stock_minimo => 'bajo_minimo',
                        $producto->stock_maximo !== null && (float) $producto->stock_maximo > 0 && $cantidad > (float) $producto->stock_maximo => 'sobre_maximo',
                        default => 'normal',
                    },
                ];
            })
            ->filter(fn ($a) => $a['activo'] || $a['cantidad'] > 0)
            ->values();

        $lotes = StockLote::query()
            ->where('stock_lotes.producto_id', $producto->id)
            ->where('stock_lotes.cantidad', '>', 0)
            ->join('lotes', 'lotes.id', '=', 'stock_lotes.lote_id')
            ->orderBy('lotes.fecha_vencimiento')
            ->with(['almacen:id,codigo,nombre', 'lote:id,numero_lote,fecha_vencimiento,estado'])
            ->get(['stock_lotes.*'])
            ->map(fn (StockLote $s) => [
                'id' => $s->id,
                'lote_id' => $s->lote_id,
                'numero_lote' => $s->lote->numero_lote,
                'fecha_vencimiento' => $s->lote->fecha_vencimiento->toDateString(),
                'estado' => $s->lote->estado,
                'almacen' => $s->almacen->nombre,
                'cantidad' => (float) $s->cantidad,
                'reservado' => (float) $s->cantidad_reservada,
                'costo_unitario' => (float) $s->costo_unitario,
            ]);

        $movimientos = Kardex::query()
            ->where('producto_id', $producto->id)
            ->with(['almacen:id,codigo,nombre', 'lote:id,numero_lote'])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(function (Kardex $k) {
                $k->setAttribute('documento_url', EnlaceDocumento::url($k->documento_type, $k->documento_id));

                return $k;
            });

        return Inertia::render('almacen/productos/Detalle', [
            'producto' => $producto,
            'almacenes' => $almacenes,
            'lotes' => $lotes,
            'movimientos' => $movimientos,
            'diasAlerta' => PendientesAlmacen::diasAlerta(),
            ...$this->props($request),
        ]);
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        foreach (['categoria_id', 'laboratorio_id'] as $campo) {
            $query->when(is_numeric($request->input($campo)), fn ($q) => $q->where($campo, $request->integer($campo)));
        }
        $query->when($request->filled('condicion_venta'), fn ($q) => $q->where('condicion_venta', $request->input('condicion_venta')));
    }

    protected function props(Request $request): array
    {
        return [
            'categorias' => Categoria::query()->with('padre:id,nombre')->get(['id', 'nombre', 'parent_id'])
                ->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->padre ? "{$c->padre->nombre} › {$c->nombre}" : $c->nombre])
                ->sortBy('nombre')->values(),
            'laboratorios' => Laboratorio::query()->orderBy('nombre')->get(['id', 'nombre']),
            'formas' => FormaFarmaceutica::query()->orderBy('nombre')->get(['id', 'nombre']),
            'unidades' => UnidadMedida::query()->orderBy('nombre')->get(['id', 'codigo', 'nombre']),
        ];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        $reglas = [
            'codigo' => ['required', 'string', 'max:30', Rule::unique('productos')->ignore($registro)],
            'codigo_digemid' => ['nullable', 'string', 'max:30'],
            'nombre' => ['required', 'string', 'max:255'],
            'principio_activo' => ['nullable', 'string', 'max:255'],
            'concentracion' => ['nullable', 'string', 'max:100'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')],
            'laboratorio_id' => ['nullable', 'integer', Rule::exists('laboratorios', 'id')],
            'forma_farmaceutica_id' => ['nullable', 'integer', Rule::exists('formas_farmaceuticas', 'id')],
            'registro_sanitario' => ['nullable', 'string', 'max:50'],
            'vencimiento_registro' => ['nullable', 'date'],
            'tipo_afectacion_igv' => ['required', Rule::in(['10', '20', '30'])],
            'condicion_venta' => ['required', Rule::in(['LIBRE', 'RECETA', 'RECETA_RETENIDA'])],
            'controlado' => ['boolean'],
            'condicion_almacenamiento' => ['required', Rule::in(['AMBIENTE', 'REFRIGERADO', 'CONGELADO'])],
            'temperatura_min' => ['nullable', 'numeric', 'between:-50,50'],
            'temperatura_max' => ['nullable', 'numeric', 'between:-50,50', 'gte:temperatura_min'],
            'stock_minimo' => ['required', 'numeric', 'min:0'],
            'stock_maximo' => ['nullable', 'numeric', 'min:0'],
            'activo' => ['boolean'],
            'presentaciones' => ['required', 'array', 'min:1', function (string $attr, mixed $valor, Closure $fail) {
                $base = collect($valor)->filter(fn ($p) => (float) ($p['factor'] ?? 0) === 1.0)->count();
                if ($base !== 1) {
                    $fail('Debe existir exactamente una presentación con factor 1 (unidad mínima).');
                }
            }],
            'presentaciones.*.id' => ['nullable', 'integer'],
            'presentaciones.*.unidad_medida_id' => ['required', 'integer', Rule::exists('unidades_medida', 'id')],
            'presentaciones.*.nombre' => ['required', 'string', 'max:100'],
            'presentaciones.*.factor' => ['required', 'numeric', 'gt:0', 'distinct'],
            'presentaciones.*.precio_venta' => ['required', 'numeric', 'min:0'],
            'presentaciones.*.es_compra' => ['boolean'],
            'presentaciones.*.es_venta' => ['boolean'],
            'presentaciones.*.activo' => ['boolean'],
        ];

        foreach ((array) $request->input('presentaciones', []) as $i => $p) {
            $reglas["presentaciones.{$i}.codigo_barras"] = ['nullable', 'string', 'max:50', 'distinct',
                Rule::unique('producto_presentaciones', 'codigo_barras')->ignore($p['id'] ?? null)];
        }

        return $reglas;
    }

    protected function atributos(): array
    {
        return [
            'codigo' => 'código',
            'codigo_digemid' => 'código DIGEMID',
            'categoria_id' => 'categoría',
            'laboratorio_id' => 'laboratorio',
            'forma_farmaceutica_id' => 'forma farmacéutica',
            'vencimiento_registro' => 'vencimiento del registro',
            'tipo_afectacion_igv' => 'afectación IGV',
            'condicion_venta' => 'condición de venta',
            'temperatura_min' => 'temperatura mínima',
            'temperatura_max' => 'temperatura máxima',
            'stock_minimo' => 'stock mínimo',
            'stock_maximo' => 'stock máximo',
            'presentaciones.*.unidad_medida_id' => 'unidad',
            'presentaciones.*.nombre' => 'nombre de presentación',
            'presentaciones.*.factor' => 'factor',
            'presentaciones.*.codigo_barras' => 'código de barras',
            'presentaciones.*.precio_venta' => 'precio',
        ];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        /** @var Producto $registro */
        $presentaciones = collect($datos['presentaciones'])->values();
        $base = $presentaciones->first(fn ($p) => (float) $p['factor'] === 1.0);

        $registro->fill(Arr::except($datos, 'presentaciones'));
        $registro->unidad_minima_id = $base['unidad_medida_id'];
        $registro->save();

        // Una sola presentación por defecto para compra y otra para venta (la última marcada)
        $compra = $presentaciones->keys()->filter(fn ($k) => ! empty($presentaciones[$k]['es_compra']))->last();
        $venta = $presentaciones->keys()->filter(fn ($k) => ! empty($presentaciones[$k]['es_venta']))->last();

        $conservar = [];
        foreach ($presentaciones as $k => $p) {
            $presentacion = isset($p['id'])
                ? $registro->presentaciones()->findOrNew($p['id'])
                : new ProductoPresentacion;
            $presentacion->fill([
                ...Arr::only($p, ['unidad_medida_id', 'nombre', 'factor', 'codigo_barras', 'precio_venta']),
                'producto_id' => $registro->id,
                'es_compra' => $k === $compra,
                'es_venta' => $k === $venta,
                'activo' => $p['activo'] ?? true,
            ])->save();
            $conservar[] = $presentacion->id;
        }

        // Las presentaciones quitadas se eliminan; si ya se usaron en documentos, se desactivan
        foreach (ProductoPresentacion::query()->where('producto_id', $registro->id)->whereKeyNot($conservar)->get() as $sobrante) {
            try {
                $sobrante->delete();
            } catch (QueryException) {
                $sobrante->update(['activo' => false]);
            }
        }

        return $registro;
    }
}
