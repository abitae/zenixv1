<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Productos\Categoria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoriaController extends CatalogoController
{
    protected string $modelo = Categoria::class;

    protected string $vista = 'maestros/productos/Categorias';

    protected string $etiqueta = 'Categoría';

    protected array $ordenables = ['nombre', 'productos_count'];

    protected array $filtrosExtra = ['parent_id'];

    protected function consulta(Request $request): Builder
    {
        return Categoria::query()->with('padre:id,nombre')->withCount(['productos', 'subcategorias']);
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        $query->when($request->input('parent_id') === 'raiz', fn ($q) => $q->whereNull('parent_id'))
            ->when(is_numeric($request->input('parent_id')), fn ($q) => $q->where('parent_id', $request->integer('parent_id')));
    }

    protected function props(Request $request): array
    {
        return ['padres' => Categoria::query()->whereNull('parent_id')->orderBy('nombre')->get(['id', 'nombre'])];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'parent_id' => ['nullable', 'integer', Rule::exists('categorias', 'id'), Rule::notIn(array_filter([$registro?->id]))],
            'nombre' => ['required', 'string', 'max:255'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return ['parent_id' => 'categoría padre'];
    }
}
