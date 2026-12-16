<?php

use App\Http\Controllers\Compras\CotizacionCompraController;
use App\Http\Controllers\Compras\OrdenCompraController;
use App\Http\Controllers\Compras\RequerimientoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Compras: requerimientos y cotizaciones de proveedores
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->prefix('compras')->name('compras.')->group(function () {
    Route::get('requerimientos/productos', [RequerimientoController::class, 'productos'])->name('requerimientos.productos');
    Route::get('requerimientos/proveedores-sugeridos', [RequerimientoController::class, 'proveedoresSugeridos'])->name('requerimientos.proveedores_sugeridos');

    Route::resource('requerimientos', RequerimientoController::class)
        ->parameters(['requerimientos' => 'requerimiento'])
        ->whereNumber('requerimiento');

    Route::prefix('requerimientos/{requerimiento}')->whereNumber('requerimiento')->name('requerimientos.')->group(function () {
        Route::get('pdf', [RequerimientoController::class, 'pdf'])->name('pdf');
        Route::post('enviar', [RequerimientoController::class, 'enviar'])->name('enviar');
        Route::post('anular', [RequerimientoController::class, 'anular'])->name('anular');

        Route::post('cotizaciones', [CotizacionCompraController::class, 'store'])->name('cotizaciones.store');
        Route::put('cotizaciones/{cotizacion}', [CotizacionCompraController::class, 'update'])->whereNumber('cotizacion')->name('cotizaciones.update');
        Route::delete('cotizaciones/{cotizacion}', [CotizacionCompraController::class, 'destroy'])->whereNumber('cotizacion')->name('cotizaciones.destroy');

        Route::post('adjudicar', [CotizacionCompraController::class, 'adjudicar'])->name('adjudicar');
        Route::post('reabrir', [CotizacionCompraController::class, 'reabrir'])->name('reabrir');
        Route::post('ordenes', [OrdenCompraController::class, 'generar'])->name('ordenes.generar');
    });

    Route::get('ordenes-compra/{orden}/pdf', [OrdenCompraController::class, 'pdf'])->whereNumber('orden')->name('ordenes_compra.pdf');
});
