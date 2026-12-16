<?php

namespace App\Http\Controllers\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportación a CSV (abre en Excel) de un listado con los mismos filtros de pantalla: `?exportar=csv`.
 * Se escribe en streaming por bloques para no cargar todo el resultado en memoria.
 */
trait ExportaCsv
{
    protected function quiereCsv(Request $request): bool
    {
        return $request->input('exportar') === 'csv';
    }

    /**
     * @param  Builder<Model>  $query  Consulta ya filtrada y ordenada
     * @param  array<string, Closure(mixed): mixed>  $columnas  Encabezado => valor de la fila
     */
    protected function exportarCsv(Builder $query, string $nombre, array $columnas): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $columnas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF"); // BOM: Excel reconoce las tildes
            fputcsv($salida, array_keys($columnas), escape: '');

            foreach ($query->lazy(500) as $fila) {
                fputcsv($salida, array_map(fn (Closure $valor) => $valor($fila), array_values($columnas)), escape: '');
            }

            fclose($salida);
        }, $nombre.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** "NOTA_VENTA" → "Nota venta" para que el CSV se lea mejor. */
    protected static function textoCsv(?string $valor): string
    {
        return $valor ? ucfirst(mb_strtolower(str_replace('_', ' ', $valor))) : '';
    }

    /** Fecha en formato dd/mm/aaaa para el CSV. */
    protected static function fechaCsv(mixed $fecha): string
    {
        return $fecha ? Carbon::parse($fecha)->format('d/m/Y') : '';
    }
}
