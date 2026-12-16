<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Totales al pie de un listado, agrupados por moneda (no se suman soles con dólares).
 */
trait TotalesPorMoneda
{
    /**
     * @param  list<string>  $columnas  Columnas numéricas a sumar.
     * @return list<array<string, mixed>> [{codigo, simbolo, documentos, <columna>: float}]
     */
    protected function totalesPorMoneda(Builder $query, array $columnas): array
    {
        $tabla = $query->getModel()->getTable();

        $consulta = $query->toBase()->cloneWithout(['columns', 'orders', 'limit', 'offset'])
            ->join('monedas as m_tot', 'm_tot.id', '=', "{$tabla}.moneda_id")
            ->groupBy('m_tot.id', 'm_tot.codigo', 'm_tot.simbolo')
            ->orderBy('m_tot.id')
            ->selectRaw('m_tot.codigo, m_tot.simbolo, count(*) as documentos');

        foreach ($columnas as $columna) {
            $consulta->selectRaw("sum({$tabla}.{$columna}) as {$columna}");
        }

        return $consulta->get()->map(fn ($fila) => [
            'codigo' => $fila->codigo,
            'simbolo' => $fila->simbolo,
            'documentos' => (int) $fila->documentos,
            ...collect($columnas)->mapWithKeys(fn ($c) => [$c => (float) $fila->{$c}])->all(),
        ])->values()->all();
    }
}
