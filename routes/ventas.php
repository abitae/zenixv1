<?php

use App\Http\Controllers\Ventas\ComisionController;
use App\Http\Controllers\Ventas\ComprobanteVentaController;
use App\Http\Controllers\Ventas\CotizacionVentaController;
use App\Http\Controllers\Ventas\CuentaCobrarController;
use App\Http\Controllers\Ventas\NotaCreditoController;
use App\Http\Controllers\Ventas\PedidoVentaController;
use App\Http\Controllers\Ventas\ReglaComisionController;
use App\Http\Controllers\Ventas\SelectorVentaController;
use App\Http\Middleware\AccesoMaestros;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ventas: cotizaciones, pedidos, comprobantes, notas de crédito, cuentas por cobrar y comisiones
|--------------------------------------------------------------------------
| Los nombres siguen modulo.pantalla.accion para que AccesoMaestros resuelva el permiso.
*/

Route::middleware(['auth', 'verified', AccesoMaestros::class])->prefix('ventas')->name('ventas.')->group(function () {
    // Búsquedas compartidas por los formularios (permisos auxiliares en AccesoMaestros)
    Route::get('selector/clientes', [SelectorVentaController::class, 'clientes'])->name('selector.clientes');
    Route::get('selector/productos', [SelectorVentaController::class, 'productos'])->name('selector.productos');
    Route::get('selector/pedidos', [SelectorVentaController::class, 'pedidos'])->name('selector.pedidos');
    Route::get('selector/comprobantes', [SelectorVentaController::class, 'comprobantes'])->name('selector.comprobantes');

    Route::resource('cotizaciones', CotizacionVentaController::class)
        ->except(['destroy'])
        ->parameters(['cotizaciones' => 'cotizacion'])
        ->whereNumber('cotizacion');
    Route::prefix('cotizaciones/{cotizacion}')->whereNumber('cotizacion')->name('cotizaciones.')->controller(CotizacionVentaController::class)->group(function () {
        Route::get('pdf', 'pdf')->name('pdf');
        Route::post('enviar', 'enviar')->name('enviar');
        Route::post('aceptar', 'aceptar')->name('aceptar');
        Route::post('rechazar', 'rechazar')->name('rechazar');
        Route::post('convertir', 'convertir')->name('convertir');
        Route::post('anular', 'anular')->name('anular');
        Route::post('duplicar', 'duplicar')->name('duplicar');
    });

    Route::resource('pedidos', PedidoVentaController::class)
        ->except(['destroy'])
        ->parameters(['pedidos' => 'pedido'])
        ->whereNumber('pedido');
    Route::prefix('pedidos/{pedido}')->whereNumber('pedido')->name('pedidos.')->controller(PedidoVentaController::class)->group(function () {
        Route::get('pdf', 'pdf')->name('pdf');
        Route::post('aprobar', 'aprobar')->name('aprobar');
        Route::post('anular', 'anular')->name('anular');
    });

    Route::resource('comprobantes', ComprobanteVentaController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['comprobantes' => 'comprobante'])
        ->whereNumber('comprobante');
    Route::get('comprobantes/{comprobante}/pdf', [ComprobanteVentaController::class, 'pdf'])->whereNumber('comprobante')->name('comprobantes.pdf');
    Route::post('comprobantes/{comprobante}/anular', [ComprobanteVentaController::class, 'anular'])->whereNumber('comprobante')->name('comprobantes.anular');

    Route::resource('notas-credito', NotaCreditoController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->names('notas_credito')
        ->parameters(['notas-credito' => 'nota'])
        ->whereNumber('nota');
    Route::get('notas-credito/{nota}/pdf', [NotaCreditoController::class, 'pdf'])->whereNumber('nota')->name('notas_credito.pdf');
    Route::post('notas-credito/{nota}/anular', [NotaCreditoController::class, 'anular'])->whereNumber('nota')->name('notas_credito.anular');

    Route::get('cuentas-por-cobrar', [CuentaCobrarController::class, 'index'])->name('cuentas_cobrar.index');
    Route::post('cuentas-por-cobrar/cobros', [CuentaCobrarController::class, 'cobrarVarios'])->name('cuentas_cobrar.cobrar_varios');
    Route::post('cuentas-por-cobrar/{venta}/cobros', [CuentaCobrarController::class, 'cobrar'])->whereNumber('venta')->name('cuentas_cobrar.cobrar');
    Route::get('cobros/{cobro}/pdf', [CuentaCobrarController::class, 'cobroPdf'])->whereNumber('cobro')->name('cobros.pdf');
    Route::post('cobros/{cobro}/anular', [CuentaCobrarController::class, 'anularCobro'])->whereNumber('cobro')->name('cobros.anular');

    Route::get('comisiones', [ComisionController::class, 'index'])->name('comisiones.index');
    Route::post('comisiones/liquidar', [ComisionController::class, 'liquidar'])->name('comisiones.liquidar');
    Route::prefix('liquidaciones/{liquidacion}')->whereNumber('liquidacion')->name('liquidaciones.')->controller(ComisionController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('ajustes', 'ajustar')->name('ajustar');
        Route::post('aprobar', 'aprobar')->name('aprobar');
        Route::post('pagar', 'pagar')->name('pagar');
        Route::delete('/', 'descartar')->name('descartar');
    });

    Route::get('reglas-comision', [ReglaComisionController::class, 'index'])->name('reglas_comision.index');
    Route::post('reglas-comision', [ReglaComisionController::class, 'store'])->name('reglas_comision.store');
    Route::put('reglas-comision/{id}', [ReglaComisionController::class, 'update'])->whereNumber('id')->name('reglas_comision.update');
    Route::delete('reglas-comision/{id}', [ReglaComisionController::class, 'destroy'])->whereNumber('id')->name('reglas_comision.destroy');
});
