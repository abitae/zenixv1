<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SerieController extends CatalogoController
{
    public const TIPOS = [
        'FACTURA' => 'Factura',
        'BOLETA' => 'Boleta',
        'NOTA_CREDITO' => 'Nota de crédito',
        'NOTA_VENTA' => 'Nota de venta',
        'COTIZACION_VENTA' => 'Cotización de venta',
        'PEDIDO' => 'Pedido de venta',
        'NOTA_INGRESO' => 'Nota de ingreso',
        'ORDEN_COMPRA' => 'Orden de compra',
        'SOLICITUD_COTIZACION' => 'Solicitud de cotización',
        'TRANSFERENCIA' => 'Transferencia',
        'AJUSTE' => 'Ajuste de inventario',
        'COBRO' => 'Cobro',
        'PAGO' => 'Pago',
        'LIQUIDACION_COMISION' => 'Liquidación de comisiones',
    ];

    protected string $modelo = Serie::class;

    protected string $vista = 'maestros/configuracion/Series';

    protected string $etiqueta = 'Serie';

    protected array $buscables = ['serie', 'tipo_documento'];

    protected array $ordenables = ['serie', 'tipo_documento', 'correlativo'];

    protected string $ordenDefecto = 'tipo_documento';

    protected array $filtrosExtra = ['almacen_id', 'tipo_documento'];

    protected function consulta(Request $request): Builder
    {
        return Serie::query()->with('almacen:id,codigo,nombre');
    }

    protected function filtrar(Builder $query, Request $request): void
    {
        $query->when($request->input('almacen_id') === 'global', fn ($q) => $q->whereNull('almacen_id'))
            ->when(is_numeric($request->input('almacen_id')), fn ($q) => $q->where('almacen_id', $request->integer('almacen_id')))
            ->when($request->filled('tipo_documento'), fn ($q) => $q->where('tipo_documento', $request->input('tipo_documento')));
    }

    protected function props(Request $request): array
    {
        return [
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'tipos' => collect(self::TIPOS)->map(fn ($nombre, $valor) => ['value' => $valor, 'label' => $nombre])->values(),
        ];
    }

    protected function reglas(Request $request, ?Model $registro): array
    {
        if (is_string($request->serie)) {
            $request->merge(['serie' => strtoupper(trim($request->serie))]);
        }

        return [
            'almacen_id' => ['prohibited_if:tipo_documento,NOTA_INGRESO,ORDEN_COMPRA,SOLICITUD_COTIZACION,PAGO', 'nullable', 'integer', Rule::exists('almacenes', 'id')],
            'tipo_documento' => ['required', Rule::in(array_keys(self::TIPOS))],
            'serie' => ['required', 'string', 'max:10', Rule::unique('series')->where('tipo_documento', $request->input('tipo_documento'))->ignore($registro)],
            'correlativo' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'es_electronico' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }

    protected function atributos(): array
    {
        return ['almacen_id' => 'sucursal', 'tipo_documento' => 'tipo de documento'];
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        $datos['serie'] = strtoupper($datos['serie']);
        if (! array_key_exists('almacen_id', $datos)) {
            $datos['almacen_id'] = $registro->almacen_id;
        }
        $this->comprobarSerie($registro, $datos);
        $registro->fill($datos)->save();

        return $registro;
    }
}
