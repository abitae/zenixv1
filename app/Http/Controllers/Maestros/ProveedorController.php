<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Configuracion\Moneda;
use App\Models\Terceros\Proveedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class ProveedorController extends TerceroController
{
    use SincronizaHijos;

    protected string $modelo = Proveedor::class;

    protected string $vista = 'maestros/terceros/Proveedores';

    protected string $etiqueta = 'Proveedor';

    protected array $buscables = ['numero_documento', 'razon_social', 'nombre_comercial', 'email'];

    protected array $ordenables = ['razon_social', 'numero_documento', 'deuda', 'productos_count'];

    protected string $ordenDefecto = 'razon_social';

    protected array $filtrosExtra = ['moneda_id'];

    protected function consulta(Request $request): Builder
    {
        return $this->conImportes(Proveedor::query()
            ->with(['moneda:id,codigo,simbolo', 'contactoPrincipal'])
            ->withCount('productos'));
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        $query->when(is_numeric($request->input('moneda_id')), fn ($q) => $q->where('moneda_id', $request->integer('moneda_id')));
    }

    protected function props(Request $request): array
    {
        return ['monedas' => Moneda::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre'])];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        $documento = match ($request->input('tipo_documento')) {
            'RUC' => 'digits:11',
            'DNI' => 'digits:8',
            default => 'max:15',
        };

        return [
            'tipo_documento' => ['required', Rule::in(['RUC', 'DNI', 'CE'])],
            'numero_documento' => ['required', 'string', $documento, Rule::unique('proveedores')->ignore($registro)],
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre_comercial' => ['nullable', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'moneda_id' => ['nullable', 'integer', Rule::exists('monedas', 'id')->where('activo', true)],
            'dias_credito' => ['required', 'integer', 'min:0', 'max:365'],
            'activo' => ['boolean'],
            'contactos' => ['array'],
            'contactos.*.id' => ['nullable', 'integer', 'distinct'],
            'contactos.*.nombre' => ['required', 'string', 'max:255'],
            'contactos.*.cargo' => ['nullable', 'string', 'max:100'],
            'contactos.*.telefono' => ['nullable', 'string', 'max:30'],
            'contactos.*.email' => ['nullable', 'email', 'max:255'],
            'contactos.*.principal' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return [
            'tipo_documento' => 'tipo de documento',
            'numero_documento' => 'número de documento',
            'razon_social' => 'razón social',
            'nombre_comercial' => 'nombre comercial',
            'direccion' => 'dirección',
            'telefono' => 'teléfono',
            'moneda_id' => 'moneda',
            'dias_credito' => 'días de crédito',
            'contactos.*.nombre' => 'nombre del contacto',
            'contactos.*.email' => 'email del contacto',
        ];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        /** @var Proveedor $registro */
        $registro->fill(Arr::except($datos, 'contactos'))->save();
        if (array_key_exists('contactos', $datos)) {
            $this->sincronizarHijos($registro->contactos(), $datos['contactos'], ['nombre', 'cargo', 'telefono', 'email', 'principal']);
        }

        return $registro;
    }
}
