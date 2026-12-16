<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FiltroController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
Route::post('filtros', FiltroController::class)->middleware(['auth'])->name('filtros.guardar');

require __DIR__.'/maestros.php';
require __DIR__.'/compras.php';
require __DIR__.'/portal.php';
