<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Productos\FormaFarmaceutica;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FormaFarmaceuticaController extends CatalogoController
{
    protected string $modelo = FormaFarmaceutica::class;

    protected string $vista = 'maestros/productos/FormasFarmaceuticas';

    protected string $etiqueta = 'Forma farmacéutica';

    protected array $ordenables = ['nombre', 'productos_count'];

    protected bool $tieneActivo = false;

    protected function consulta(Request $request): Builder
    {
        return FormaFarmaceutica::query()->withCount('productos');
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100', Rule::unique('formas_farmaceuticas')->ignore($registro)],
        ];
    }
}
