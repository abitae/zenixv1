<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Maestros\CatalogoController;
use App\Models\Comisiones\ReglaComision;
use App\Models\Productos\Categoria;
use App\Models\Productos\Laboratorio;
use App\Models\Terceros\Vendedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Reglas de comisión: porcentaje por vendedor, categoría, laboratorio o producto (vacío = todos).
 * Gana la regla vigente más específica (producto > laboratorio > categoría > general), luego la del vendedor
 * y la de mayor prioridad. Sin regla se usa el porcentaje del vendedor.
 */
class ReglaComisionController extends CatalogoController
{
    protected string $modelo = ReglaComision::class;

    protected string $vista = 'ventas/ReglasComision';

    protected string $etiqueta = 'Regla de comisión';

    protected array $buscables = [];

    protected array $ordenables = ['porcentaje', 'prioridad', 'vigente_desde', 'vigente_hasta'];

    protected string $ordenDefecto = 'prioridad';

    protected array $filtrosExtra = ['vendedor_id'];

    protected function consulta(Request $request): Builder
    {
        return ReglaComision::query()->with(['vendedor:id,nombres', 'categoria:id,nombre', 'laboratorio:id,nombre', 'producto:id,codigo,nombre']);
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        $query->when($request->input('vendedor_id') === 'todos', fn ($q) => $q->whereNull('vendedor_id'))
            ->when(is_numeric($request->input('vendedor_id')), fn ($q) => $q->where('vendedor_id', $request->integer('vendedor_id')));
        if ($texto = trim((string) $request->input('q'))) {
            $query->where(fn ($w) => $w->whereHas('producto', fn ($p) => $p->buscar($texto))
                ->orWhereHas('laboratorio', fn ($l) => $l->where('nombre', 'like', "%{$texto}%"))
                ->orWhereHas('categoria', fn ($c) => $c->where('nombre', 'like', "%{$texto}%")));
        }
    }

    protected function props(Request $request): array
    {
        return [
            'vendedores' => Vendedor::query()->orderBy('nombres')->get(['id', 'nombres', 'comision_porcentaje', 'base_comision']),
            'categorias' => Categoria::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'laboratorios' => Laboratorio::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
        ];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'vendedor_id' => ['nullable', 'integer', Rule::exists('vendedores', 'id')],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')],
            'laboratorio_id' => ['nullable', 'integer', Rule::exists('laboratorios', 'id')],
            'producto_id' => ['nullable', 'integer', Rule::exists('productos', 'id')],
            'porcentaje' => ['required', 'numeric', 'min:0', 'max:100'],
            'prioridad' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'vigente_desde' => ['nullable', 'date'],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde'],
            'activo' => ['boolean'],
        ];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        $registro->fill([...$datos, 'prioridad' => (int) ($datos['prioridad'] ?? 0)])->save();

        return $registro;
    }

    protected function atributos(): array
    {
        return ['vendedor_id' => 'vendedor', 'categoria_id' => 'categoría', 'laboratorio_id' => 'laboratorio', 'producto_id' => 'producto', 'vigente_desde' => 'vigente desde', 'vigente_hasta' => 'vigente hasta'];
    }
}
