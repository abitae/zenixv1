<?php

namespace App\Services\Ventas;

use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\TipoCambio;
use App\Models\Inventario\Almacen;
use App\Models\Productos\ListaPrecio;
use App\Models\Productos\ListaPrecioDetalle;
use App\Models\Productos\Producto;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use App\Services\Inventario\ConsultaStock;
use Illuminate\Support\Collection;

/**
 * Datos de apoyo para los formularios de venta: cliente con su crédito y direcciones, productos con el precio
 * de la lista y el disponible por almacén, y catálogos de cabecera.
 */
class OpcionesVenta
{
    public function __construct(private ConsultaStock $stock) {}

    public function cliente(Cliente $c): array
    {
        $c->loadMissing(['direcciones' => fn ($q) => $q->orderByDesc('principal')->orderBy('id')]);
        $limite = (float) $c->limite_credito;

        return [
            'id' => $c->id,
            'tipo_documento' => $c->tipo_documento,
            'numero_documento' => $c->numero_documento,
            'razon_social' => $c->razon_social,
            'lista_precio_id' => $c->lista_precio_id,
            'vendedor_id' => $c->vendedor_id,
            'condicion_pago' => $c->condicion_pago,
            'dias_credito' => (int) $c->dias_credito,
            'limite_credito' => $limite,
            'bloqueado' => (bool) $c->bloqueado,
            // Solo en PEN: no se convierten otras monedas
            'credito_disponible' => $limite > 0 ? round($limite - $c->deudaPendiente('PEN'), 2) : null,
            'direccion_fiscal' => $c->direccion_fiscal,
            'direcciones' => $c->direcciones->map(fn ($d) => $d->only(['id', 'nombre', 'direccion', 'principal']))->values(),
        ];
    }

    /**
     * Productos con presentaciones vendibles, precio de la lista (o el base) y disponible en el almacén.
     *
     * @param  Collection<int, Producto>  $productos
     */
    public function productos(Collection $productos, ?int $listaId, ?int $almacenId): Collection
    {
        $productos->loadMissing(['laboratorio:id,nombre', 'presentaciones' => fn ($q) => $q->where('activo', true)->orderBy('factor')]);
        $presentaciones = $productos->flatMap->presentaciones->pluck('id');
        $lista = $listaId
            ? ListaPrecioDetalle::query()->where('lista_precio_id', $listaId)->whereIn('producto_presentacion_id', $presentaciones)->get()->keyBy('producto_presentacion_id')
            : collect();
        $disponible = $this->disponibles($productos->modelKeys(), $almacenId);

        return $productos->map(fn (Producto $p) => [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => $p->nombre,
            'concentracion' => $p->concentracion,
            'laboratorio' => $p->laboratorio?->nombre,
            'tipo_afectacion_igv' => $p->tipo_afectacion_igv ?? '10',
            'stock_almacen' => (float) ($disponible[$p->id] ?? 0),
            'presentaciones' => $p->presentaciones
                ->filter(fn ($x) => $x->es_venta || $x->factor == 1 || $p->presentaciones->where('es_venta', true)->isEmpty())
                ->map(fn ($x) => [
                    'id' => $x->id,
                    'nombre' => $x->nombre,
                    'factor' => (float) $x->factor,
                    'es_compra' => (bool) $x->es_compra,
                    'es_venta' => (bool) $x->es_venta,
                    'precio' => (float) ($lista[$x->id]->precio ?? $x->precio_venta),
                    'precio_minimo' => isset($lista[$x->id]) && $lista[$x->id]->precio_minimo !== null ? (float) $lista[$x->id]->precio_minimo : null,
                ])->values(),
        ])->values();
    }

    /** Disponible (unidad mínima) por producto: lotes liberados, vigentes y sin reservar. */
    public function disponibles(array $productoIds, ?int $almacenId): Collection
    {
        if (! $productoIds) {
            return collect();
        }

        return $this->stock->disponibles()
            ->whereIn('stock_lotes.producto_id', $productoIds)
            ->when($almacenId, fn ($q) => $q->where('stock_lotes.almacen_id', $almacenId))
            ->addSelect('stock_lotes.producto_id')
            ->groupBy('stock_lotes.producto_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->producto_id => (float) $f->disponible]);
    }

    /** Catálogos de cabecera de los documentos de venta. */
    public function catalogos(?int $almacenDefecto): array
    {
        $hoy = now()->toDateString();

        return [
            'almacenes' => Almacen::query()->where('activo', true)->where('permite_venta', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'es_principal']),
            'monedas' => Moneda::query()->where('activo', true)->orderByDesc('es_base')->get(['id', 'codigo', 'simbolo', 'es_base']),
            'vendedores' => Vendedor::query()->where('activo', true)->orderBy('nombres')->get(['id', 'codigo', 'nombres']),
            'listasPrecio' => ListaPrecio::query()->where('activo', true)->orderByDesc('es_defecto')->orderBy('nombre')->get(['id', 'nombre', 'moneda_id', 'es_defecto']),
            'tiposCambio' => Moneda::query()->where('es_base', false)->pluck('id')->mapWithKeys(fn ($id) => [$id => TipoCambio::para($id, $hoy)]),
            'igv' => LineasVenta::igvPorcentaje(),
            'almacenDefecto' => $almacenDefecto ?? Almacen::query()->where('es_principal', true)->value('id'),
        ];
    }
}
