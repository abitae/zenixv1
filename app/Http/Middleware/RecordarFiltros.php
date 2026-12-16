<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica a los listados (rutas GET "*.index") los filtros guardados en la sesión por FiltroController,
 * para que la URL no muestre filtros, orden ni página y aun así se conserven al recargar.
 * Un parámetro presente en la URL tiene prioridad sobre el guardado.
 */
class RecordarFiltros
{
    public static function clave(string $ruta): string
    {
        return 'filtros.'.str_replace('.', '_', $ruta);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $nombre = $request->route()?->getName();

        if ($request->isMethod('GET') && $nombre && str_ends_with($nombre, '.index') && $request->hasSession()) {
            $guardados = $request->session()->get(self::clave($nombre), []);

            if (is_array($guardados) && $guardados) {
                $request->query->add(array_diff_key($guardados, $request->query->all()));
                $request->merge(array_diff_key($guardados, $request->all()));
            }
        }

        return $next($request);
    }
}
