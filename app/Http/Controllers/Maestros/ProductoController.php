<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Productos\Categoria;
use App\Models\Productos\FormaFarmaceutica;
use App\Models\Productos\Laboratorio;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class ProductoController extends CatalogoController
{
    protected string $modelo = Producto::class;

    protected string $vista = 'maestros/productos/Productos';

    protected string $etiqueta = 'Producto';

    protected array $buscables = ['codigo', 'nombre', 'principio_activo', 'codigo_digemid', 'registro_sanitario'];

    protected array $ordenables = ['codigo', 'nombre', 'stock_total'];

    protected array $filtrosExtra = ['categoria_id', 'laboratorio_id', 'condicion_venta'];

    protected function consulta(Request $request): Builder
    {
        return Producto::query()
            ->with([
                'categoria:id,nombre',
                'laboratorio:id,nombre',
                'formaFarmaceutica:id,nombre',
                'unidadMinima:id,codigo,nombre',
                'presentaciones:id,producto_id,unidad_medida_id,nombre,factor,codigo_barras,precio_venta,es_compra,es_venta,activo',
            ])
            ->withSum('stock as stock_total', 'cantidad');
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
