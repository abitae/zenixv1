<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Configuracion\Moneda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonedaController extends CatalogoController
{
    protected string $modelo = Moneda::class;

    protected string $vista = 'maestros/configuracion/Monedas';

    protected string $etiqueta = 'Moneda';

    protected array $buscables = ['codigo', 'nombre'];

    protected array $ordenables = ['codigo', 'nombre'];

    protected string $ordenDefecto = 'codigo';

    protected function reglas(Request $request, ?Model $registro): array
    {
        if (is_string($request->codigo)) {
            $request->merge(['codigo' => strtoupper(trim($request->codigo))]);
        }

        return [
            'codigo' => ['required', 'string', 'regex:/^[A-Z]{3}$/', Rule::unique('monedas')->ignore($registro)],
            'nombre' => ['required', 'string', 'max:50'],
            'simbolo' => ['required', 'string', 'max:5'],
            'es_base' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return ['codigo' => 'código', 'simbolo' => 'símbolo'];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        $datos['codigo'] = strtoupper($datos['codigo']);

        return $this->guardarPredeterminado($registro, $datos, 'es_base');
    }
}
