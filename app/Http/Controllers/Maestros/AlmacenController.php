<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Inventario\Almacen;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sucursales (cada una con su almacén).
 */
class AlmacenController extends CatalogoController
{
    protected string $modelo = Almacen::class;

    protected string $vista = 'maestros/configuracion/Sucursales';

    protected string $etiqueta = 'Sucursal';

    protected array $buscables = ['codigo', 'nombre', 'direccion'];

    protected array $ordenables = ['codigo', 'nombre', 'usuarios_count'];

    protected string $ordenDefecto = 'codigo';

    protected function consulta(Request $request): Builder
    {
        return Almacen::query()->with('responsable:id,name')->withCount(['usuarios', 'series']);
    }

    protected function props(Request $request): array
    {
        return ['usuarios' => User::query()->where('activo', true)->orderBy('name')->get(['id', 'name', 'email'])];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20', Rule::unique('almacenes')->ignore($registro)],
            'nombre' => ['required', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'ubigeo' => ['nullable', 'digits:6'],
            'codigo_establecimiento' => ['nullable', 'string', 'max:4'],
            'responsable_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'es_principal' => ['boolean'],
            'permite_venta' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return [
            'codigo' => 'código',
            'direccion' => 'dirección',
            'codigo_establecimiento' => 'código de establecimiento',
            'responsable_id' => 'responsable',
        ];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        $registro->fill($datos)->save();

        if ($registro->es_principal) {
            Almacen::query()->whereKeyNot($registro->id)->update(['es_principal' => false]);
        }

        return $registro;
    }
}
