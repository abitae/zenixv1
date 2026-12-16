<?php

namespace App\Http\Controllers;

use App\Services\Compras\PendientesCompras;
use App\Services\Inventario\PendientesAlmacen;
use App\Services\Ventas\PendientesVentas;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inicio: bandeja de pendientes accionables.
 */
class DashboardController extends Controller
{
    public function __invoke(PendientesCompras $compras, PendientesAlmacen $almacen, PendientesVentas $ventas): Response
    {
        if (! request()->user()->esAdministrador()) {
            $accesos = collect(config('maestros'))->filter(fn ($item, $key) => request()->user()->puede($key.'.ver'))
                ->map(fn ($item, $key) => ['titulo' => $item[0], 'url' => route($key.($key === 'configuracion.empresa' ? '.edit' : '.index'), absolute: false)])->values();

            return Inertia::render('InicioColaborador', ['accesos' => $accesos]);
        }

        return Inertia::render('Dashboard', [
            'compras' => $compras->bandeja(),
            'almacen' => $almacen->bandeja(),
            'ventas' => $ventas->bandeja(),
        ]);
    }
}
