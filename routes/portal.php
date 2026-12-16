<?php

use App\Http\Controllers\Portal\CotizacionPortalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Portal público de proveedores (sin sesión, acceso por enlace único)
|--------------------------------------------------------------------------
*/

Route::prefix('cotizar/{token}')->whereAlphaNumeric('token')->name('portal.cotizacion.')->group(function () {
    Route::get('/', [CotizacionPortalController::class, 'show'])->middleware('throttle:60,1')->name('show');
    Route::post('/', [CotizacionPortalController::class, 'guardar'])->middleware('throttle:15,1')->name('guardar');
});
