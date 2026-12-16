<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Productos\Laboratorio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class LaboratorioController extends CatalogoController
{
    protected string $modelo = Laboratorio::class;

    protected string $vista = 'maestros/productos/Laboratorios';

    protected string $etiqueta = 'Laboratorio';

    protected array $buscables = ['nombre', 'pais'];

    protected array $ordenables = ['nombre', 'pais', 'productos_count'];

    protected function consulta(Request $request): Builder
    {
        return Laboratorio::query()->withCount('productos');
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'pais' => ['nullable', 'string', 'max:100'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return ['pais' => 'país'];
    }
}
