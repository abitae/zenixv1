<?php

namespace App\Services\Inventario;

use App\Models\Inventario\StockLote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Columnas y filtros de existencias sobre una consulta de productos (en unidad mínima).
 * El mínimo y el máximo del producto son niveles por almacén: sin almacén elegido, se alerta si algún almacén está fuera.
 */
class ConsultaStock
{
    public const ESTADOS = ['', 'con_stock', 'bajo_minimo', 'sin_stock', 'sobre_maximo'];

    /** Existencias utilizables por lote tras descontar reservas. */
    public function disponibles(): Builder
    {
        return StockLote::query()
            ->join('lotes', 'lotes.id', '=', 'stock_lotes.lote_id')
            ->where('lotes.estado', 'LIBERADO')
            ->where('lotes.fecha_vencimiento', '>=', now()->toDateString())
            ->whereColumn('stock_lotes.cantidad', '>', 'stock_lotes.cantidad_reservada')
            ->selectRaw('coalesce(sum(stock_lotes.cantidad - stock_lotes.cantidad_reservada), 0) as disponible');
    }

    /** Agrega stock, reservado, valorizado, almacenes fuera de nivel y próximo vencimiento. */
    public function columnas(Builder $query, ?int $almacenId): Builder
    {
        return $query
            ->selectSub($this->disponibles()
                ->whereColumn('stock_lotes.producto_id', 'productos.id')
                ->when($almacenId, fn ($q) => $q->where('stock_lotes.almacen_id', $almacenId)), 'disponible')
            ->selectRaw($this->suma('cantidad', $almacenId).' as stock')
            ->selectRaw($this->suma('cantidad_reservada', $almacenId).' as reservado')
            ->selectRaw($this->suma('cantidad * costo_unitario', $almacenId).' as valorizado')
            ->selectRaw('case when stock_minimo > 0 then '.PendientesAlmacen::fueraDeNivel('stock_minimo', '>', $almacenId).' else 0 end as almacenes_bajo_minimo')
            ->selectRaw('case when stock_maximo > 0 then '.PendientesAlmacen::fueraDeNivel('stock_maximo', '<', $almacenId).' else 0 end as almacenes_sobre_maximo')
            ->selectSub(fn ($s) => $s->from('stock_lotes')
                ->join('lotes', 'lotes.id', '=', 'stock_lotes.lote_id')
                ->whereColumn('stock_lotes.producto_id', 'productos.id')
                ->where('stock_lotes.cantidad', '>', 0)
                ->when($almacenId, fn ($w) => $w->where('stock_lotes.almacen_id', $almacenId))
                ->selectRaw('min(lotes.fecha_vencimiento)'), 'proximo_vencimiento');
    }

    /** Filtra por situación del stock: con_stock, bajo_minimo, sin_stock o sobre_maximo. */
    public function conEstado(Builder $query, string $estado, ?int $almacenId): Builder
    {
        $stock = DB::raw($this->suma('cantidad', $almacenId));

        return match ($estado) {
            'con_stock' => $query->where($stock, '>', 0),
            'bajo_minimo' => $query->where('stock_minimo', '>', 0)->whereRaw(PendientesAlmacen::fueraDeNivel('stock_minimo', '>', $almacenId).' > 0'),
            'sin_stock' => $query->where($stock, '<=', 0),
            'sobre_maximo' => $query->where('stock_maximo', '>', 0)->whereRaw(PendientesAlmacen::fueraDeNivel('stock_maximo', '<', $almacenId).' > 0'),
            default => $query,
        };
    }

    /** Valor total del stock de los productos de la consulta. */
    public function valorizado(Builder $productos, ?int $almacenId): float
    {
        return round((float) StockLote::query()
            ->when($almacenId, fn ($s) => $s->where('almacen_id', $almacenId))
            ->whereIn('producto_id', (clone $productos)->select('productos.id'))
            ->sum(DB::raw('cantidad * costo_unitario')), 2);
    }

    /** Subconsulta con la suma de una expresión de stock_lotes del producto (opcionalmente de un almacén). */
    private function suma(string $expresion, ?int $almacenId): string
    {
        $filtro = $almacenId ? ' and stock_lotes.almacen_id = '.(int) $almacenId : '';

        return "(select coalesce(sum({$expresion}), 0) from stock_lotes where stock_lotes.producto_id = productos.id{$filtro})";
    }
}
