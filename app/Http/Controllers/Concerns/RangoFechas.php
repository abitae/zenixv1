<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Rango de fechas de los listados: por defecto los últimos 30 días.
 * Si el usuario vacía una fecha (llega como cadena vacía) ese extremo queda sin límite.
 */
trait RangoFechas
{
    protected const DIAS_RANGO_DEFECTO = 30;

    /** @return array{desde: string, hasta: string} */
    protected function rangoFechas(Request $request): array
    {
        return [
            'desde' => $request->has('desde') ? (string) $request->input('desde') : now()->subDays(self::DIAS_RANGO_DEFECTO)->toDateString(),
            'hasta' => $request->has('hasta') ? (string) $request->input('hasta') : now()->toDateString(),
        ];
    }
}
