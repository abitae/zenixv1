<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Terceros\Vendedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VendedorController extends CatalogoController
{
    protected string $modelo = Vendedor::class;

    protected string $vista = 'maestros/terceros/Vendedores';

    protected string $etiqueta = 'Vendedor';

    protected array $buscables = ['codigo', 'nombres', 'numero_documento'];

    protected array $ordenables = ['codigo', 'nombres', 'clientes_count', 'ventas_mes'];

    protected string $ordenDefecto = 'codigo';

    protected array $filtrosExtra = ['base_comision'];

    protected function consulta(Request $request): Builder
    {
        return Vendedor::query()
            ->with(['usuario:id,name,email,almacen_defecto_id', 'usuario.almacenDefecto:id,codigo,nombre'])
            ->withCount('clientes')
            ->withSum(['ventas as ventas_mes' => fn ($q) => $q->where('estado', 'EMITIDA')
                ->whereIn('tipo_comprobante', ['FACTURA', 'BOLETA', 'NOTA_VENTA'])
                ->where('fecha_emision', '>=', now()->startOfMonth())], 'total');
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        $query->when($request->filled('base_comision'), fn ($q) => $q->where('base_comision', $request->input('base_comision')));
    }

    protected function props(Request $request): array
    {
        return ['usuarios' => User::query()->where('activo', true)->orderBy('name')->get(['id', 'name', 'email'])];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('vendedores')->ignore($registro)],
            'codigo' => ['required', 'string', 'max:20', Rule::unique('vendedores')->ignore($registro)],
            'nombres' => ['required', 'string', 'max:255'],
            'numero_documento' => ['nullable', 'string', 'max:15'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'comision_porcentaje' => ['required', 'numeric', 'between:0,100'],
            'base_comision' => ['required', Rule::in(['VENTA_NETA', 'COBRADO', 'UTILIDAD'])],
            'meta_mensual' => ['nullable', 'numeric', 'min:0'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return [
            'user_id' => 'usuario',
            'codigo' => 'código',
            'numero_documento' => 'documento',
            'telefono' => 'teléfono',
            'comision_porcentaje' => '% de comisión',
            'base_comision' => 'base de comisión',
            'meta_mensual' => 'meta mensual',
        ];
    }
}
