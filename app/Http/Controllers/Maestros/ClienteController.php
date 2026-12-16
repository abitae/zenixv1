<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Productos\ListaPrecio;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class ClienteController extends TerceroController
{
    use SincronizaHijos;

    public const TIPOS = ['FARMACIA', 'BOTICA', 'CLINICA', 'HOSPITAL', 'DISTRIBUIDOR', 'PUBLICO'];

    protected string $modelo = Cliente::class;

    protected string $vista = 'maestros/terceros/Clientes';

    protected string $etiqueta = 'Cliente';

    protected array $buscables = ['numero_documento', 'razon_social', 'email', 'telefono'];

    protected array $ordenables = ['razon_social', 'numero_documento', 'deuda', 'limite_credito'];

    protected string $ordenDefecto = 'razon_social';

    protected array $filtrosExtra = ['tipo_cliente', 'vendedor_id', 'condicion_pago', 'bloqueado'];

    protected function consulta(Request $request): Builder
    {
        return $this->conImportes(Cliente::query()
            ->withCount('direcciones')->with(['vendedor:id,codigo,nombres', 'listaPrecio:id,nombre']));
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        $query->when($request->filled('tipo_cliente'), fn ($q) => $q->where('tipo_cliente', $request->input('tipo_cliente')))
            ->when(is_numeric($request->input('vendedor_id')), fn ($q) => $q->where('vendedor_id', $request->integer('vendedor_id')))
            ->when($request->filled('condicion_pago'), fn ($q) => $q->where('condicion_pago', $request->input('condicion_pago')))
            ->when(in_array($request->input('bloqueado'), ['si', 'no'], true), fn ($q) => $q->where('bloqueado', $request->input('bloqueado') === 'si'));
    }

    protected function props(Request $request): array
    {
        return [
            'vendedores' => Vendedor::query()->where('activo', true)->orderBy('nombres')->get(['id', 'codigo', 'nombres']),
            'listas' => ListaPrecio::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'tipos' => self::TIPOS,
        ];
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
            'numero_documento' => ['required', 'string', $documento, Rule::unique('clientes')->ignore($registro)],
            'razon_social' => ['required', 'string', 'max:255'],
            'tipo_cliente' => ['required', Rule::in(self::TIPOS)],
            'autorizacion_digemid' => ['required_if:tipo_cliente,FARMACIA,BOTICA', 'nullable', 'string', 'max:255'],
            'direccion_fiscal' => ['nullable', 'string', 'max:255'],
            'ubigeo' => ['nullable', 'digits:6'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'lista_precio_id' => ['nullable', 'integer', Rule::exists('listas_precio', 'id')],
            'vendedor_id' => ['nullable', 'integer', Rule::exists('vendedores', 'id')],
            'condicion_pago' => ['required', Rule::in(['CONTADO', 'CREDITO'])],
            'limite_credito' => ['required', 'numeric', 'min:0'],
            'dias_credito' => ['required', 'integer', 'min:0', 'max:365'],
            'bloqueado' => ['boolean'],
            'activo' => ['boolean'],
            'direcciones' => ['array'],
            'direcciones.*.id' => ['nullable', 'integer', 'distinct'],
            'direcciones.*.nombre' => ['required', 'string', 'max:100'],
            'direcciones.*.direccion' => ['required', 'string', 'max:255'],
            'direcciones.*.ubigeo' => ['nullable', 'digits:6'],
            'direcciones.*.contacto' => ['nullable', 'string', 'max:255'],
            'direcciones.*.telefono' => ['nullable', 'string', 'max:30'],
            'direcciones.*.principal' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return [
            'tipo_documento' => 'tipo de documento',
            'numero_documento' => 'número de documento',
            'razon_social' => 'razón social',
            'tipo_cliente' => 'tipo de cliente',
            'direccion_fiscal' => 'dirección fiscal',
            'telefono' => 'teléfono',
            'lista_precio_id' => 'lista de precio',
            'vendedor_id' => 'vendedor',
            'condicion_pago' => 'condición de pago',
            'limite_credito' => 'límite de crédito',
            'dias_credito' => 'días de crédito',
            'direcciones.*.nombre' => 'nombre del local',
            'direcciones.*.direccion' => 'dirección',
            'direcciones.*.ubigeo' => 'ubigeo',
        ];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        /** @var Cliente $registro */
        $registro->fill(Arr::except($datos, 'direcciones'))->save();
        if (array_key_exists('direcciones', $datos)) {
            $this->sincronizarHijos($registro->direcciones(), $datos['direcciones'], ['nombre', 'direccion', 'ubigeo', 'contacto', 'telefono', 'principal']);
        }

        return $registro;
    }
}
