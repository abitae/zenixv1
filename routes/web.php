<?php

use App\Http\Controllers\AccesoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FiltroController;
use App\Http\Middleware\AccesoMaestros;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified', AccesoMaestros::class])->group(function () {
    Route::get('configuracion/accesos', [AccesoController::class, 'index'])->name('configuracion.accesos.index');
    Route::put('configuracion/accesos/{id}', [AccesoController::class, 'update'])->whereNumber('id')->name('configuracion.accesos.update');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
Route::post('filtros', FiltroController::class)->middleware(['auth'])->name('filtros.guardar');

require __DIR__.'/maestros.php';
require __DIR__.'/compras.php';
require __DIR__.'/almacen.php';
require __DIR__.'/ventas.php';
require __DIR__.'/portal.php';
