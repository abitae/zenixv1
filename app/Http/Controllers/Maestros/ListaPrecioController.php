<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Configuracion\Moneda;
use App\Models\Productos\ListaPrecio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListaPrecioController extends CatalogoController
{
    protected string $modelo = ListaPrecio::class;

    protected string $vista = 'maestros/productos/ListasPrecio';

    protected string $etiqueta = 'Lista de precio';

    protected array $ordenables = ['nombre', 'detalles_count', 'clientes_count'];

    protected function consulta(Request $request): Builder
    {
        return ListaPrecio::query()->with('moneda:id,codigo,simbolo')->withCount(['detalles', 'clientes']);
    }

    protected function props(Request $request): array
    {
        return ['monedas' => Moneda::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre'])];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100'],
            'moneda_id' => ['required', 'integer', Rule::exists('monedas', 'id')],
            'es_defecto' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return ['moneda_id' => 'moneda', 'es_defecto' => 'lista por defecto'];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        $registro->fill($datos)->save();

        if ($registro->es_defecto) {
            ListaPrecio::query()->whereKeyNot($registro->id)->update(['es_defecto' => false]);
        }

        return $registro;
    }
}
