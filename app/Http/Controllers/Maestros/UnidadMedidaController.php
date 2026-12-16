<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Productos\UnidadMedida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UnidadMedidaController extends CatalogoController
{
    protected string $modelo = UnidadMedida::class;

    protected string $vista = 'maestros/productos/UnidadesMedida';

    protected string $etiqueta = 'Unidad de medida';

    protected array $buscables = ['codigo', 'nombre'];

    protected array $ordenables = ['codigo', 'nombre', 'presentaciones_count'];

    protected bool $tieneActivo = false;

    protected function consulta(Request $request): Builder
    {
        return UnidadMedida::query()->withCount('presentaciones');
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'codigo' => ['required', 'string', 'max:10', Rule::unique('unidades_medida')->ignore($registro)],
            'nombre' => ['required', 'string', 'max:50'],
        ];
    }

    protected function atributos(): array
    {
        return ['codigo' => 'código'];
    }
}
