<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecordarFiltros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Guarda en la sesión los filtros, el orden y la página de un listado y vuelve a él con la URL limpia
 * (sin query string). El middleware RecordarFiltros los aplica al cargar el listado.
 */
class FiltroController extends Controller
{
    /** Filtros de fecha que se guardan aunque estén vacíos. */
    private const FECHAS = ['desde', 'hasta'];

    public function __invoke(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'url' => ['required', 'string', 'max:255', 'starts_with:/'],
            'filtros' => ['nullable', 'array'],
        ]);

        $ruta = $this->rutaDeListado($datos['url']);

        // Solo valores simples; se descartan los vacíos para usar los valores por defecto del listado.
        // Las fechas vacías se conservan: significan "sin límite" (por defecto el rango es de 30 días).
        // (ConvertEmptyStringsToNull convierte "" en null, por eso las fechas vacías llegan como null).
        $filtros = collect($datos['filtros'] ?? [])
            ->map(fn ($valor, $clave) => $valor === null && in_array($clave, self::FECHAS, true) ? '' : $valor)
            ->filter(fn ($valor, $clave) => is_scalar($valor) && ($valor !== '' || in_array($clave, self::FECHAS, true)))
            ->map(fn ($valor) => (string) $valor)
            ->all();

        $request->session()->put(RecordarFiltros::clave($ruta), $filtros);

        return redirect()->route($ruta, status: 303);
    }

    /** Nombre de la ruta GET "*.index" a la que corresponde la URL; cualquier otra es rechazada. */
    private function rutaDeListado(string $url): string
    {
        try {
            $ruta = Route::getRoutes()->match(Request::create(parse_url($url, PHP_URL_PATH) ?: '/', 'GET'));
        } catch (HttpException) {
            abort(404);
        }

        $nombre = $ruta->getName();
        abort_unless($nombre && str_ends_with($nombre, '.index') && ! $ruta->parameterNames(), 404);

        return $nombre;
    }
}
