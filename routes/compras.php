<?php

use App\Http\Controllers\Compras\ComprobanteCompraController;
use App\Http\Controllers\Compras\CotizacionCompraController;
use App\Http\Controllers\Compras\CuentaPagarController;
use App\Http\Controllers\Compras\OrdenCompraController;
use App\Http\Controllers\Compras\RequerimientoController;
use App\Http\Controllers\Compras\SelectorCompraController;
use App\Http\Middleware\AccesoMaestros;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Compras: requerimientos, cotizaciones, órdenes de compra, comprobantes y cuentas por pagar
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified', AccesoMaestros::class])->prefix('compras')->name('compras.')->group(function () {
    Route::get('requerimientos/productos', [RequerimientoController::class, 'productos'])->name('requerimientos.productos');
    Route::get('requerimientos/proveedores-sugeridos', [RequerimientoController::class, 'proveedoresSugeridos'])->name('requerimientos.proveedores_sugeridos');

    Route::get('cotizaciones', [CotizacionCompraController::class, 'index'])->name('cotizaciones.index');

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

    Route::get('ordenes-compra', [OrdenCompraController::class, 'index'])->name('ordenes_compra.index');
    Route::get('ordenes-compra/{orden}', [OrdenCompraController::class, 'show'])->whereNumber('orden')->name('ordenes_compra.show');
    Route::post('ordenes-compra/{orden}/anular', [OrdenCompraController::class, 'anular'])->whereNumber('orden')->name('ordenes_compra.anular');
    Route::get('ordenes-compra/{orden}/pdf', [OrdenCompraController::class, 'pdf'])->whereNumber('orden')->name('ordenes_compra.pdf');

    Route::get('comprobantes/lotes', [ComprobanteCompraController::class, 'lotes'])->name('comprobantes.lotes');
    Route::get('comprobantes/existe', [ComprobanteCompraController::class, 'existe'])->name('comprobantes.existe');
    Route::get('comprobantes/ordenes', [SelectorCompraController::class, 'facturar'])->name('comprobantes.ordenes');
    Route::get('comprobantes/proveedores', [SelectorCompraController::class, 'proveedores'])->name('comprobantes.proveedores');
    Route::resource('comprobantes', ComprobanteCompraController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['comprobantes' => 'comprobante'])
        ->whereNumber('comprobante');
    Route::post('comprobantes/{comprobante}/anular', [ComprobanteCompraController::class, 'anular'])->whereNumber('comprobante')->name('comprobantes.anular');

    Route::get('cuentas-por-pagar', [CuentaPagarController::class, 'index'])->name('cuentas_pagar.index');
    Route::post('cuentas-por-pagar/pagos', [CuentaPagarController::class, 'pagarVarios'])->name('cuentas_pagar.pagar_varios');
    Route::post('cuentas-por-pagar/{compra}/pagos', [CuentaPagarController::class, 'pagar'])->whereNumber('compra')->name('cuentas_pagar.pagar');
    Route::get('pagos/{pago}/pdf', [CuentaPagarController::class, 'pagoPdf'])->whereNumber('pago')->name('pagos.pdf');
    Route::post('pagos/{pago}/anular', [CuentaPagarController::class, 'anularPago'])->whereNumber('pago')->name('pagos.anular');
});
