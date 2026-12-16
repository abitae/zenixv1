<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Tesoreria\MetodoPago;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MetodoPagoController extends CatalogoController
{
    protected string $modelo = MetodoPago::class;

    protected string $vista = 'maestros/configuracion/MetodosPago';

    protected string $etiqueta = 'Método de pago';

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'nombre' => ['required', 'string', 'max:50', Rule::unique('metodos_pago')->ignore($registro)],
            'requiere_referencia' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }
}
