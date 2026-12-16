<?php

namespace App\Http\Controllers;

use App\Services\Compras\PendientesCompras;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inicio: bandeja de pendientes accionables.
 */
class DashboardController extends Controller
{
    public function __invoke(PendientesCompras $pendientes): Response
    {
        return Inertia::render('Dashboard', ['compras' => $pendientes->bandeja()]);
    }
}
