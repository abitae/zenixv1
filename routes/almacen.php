<?php

use App\Http\Controllers\Almacen\AjusteController;
use App\Http\Controllers\Almacen\KardexController;
use App\Http\Controllers\Almacen\LoteController;
use App\Http\Controllers\Almacen\RecepcionController;
use App\Http\Controllers\Almacen\TransferenciaController;
use App\Http\Controllers\Compras\SelectorCompraController;
use App\Http\Middleware\AccesoMaestros;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Almacén: recepciones, stock, kardex, lotes, transferencias y ajustes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified', AccesoMaestros::class])->prefix('almacen')->name('almacen.')->group(function () {
    Route::get('recepciones/ordenes', [SelectorCompraController::class, 'recibir'])->name('recepciones.ordenes');
    Route::resource('recepciones', RecepcionController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['recepciones' => 'recepcion'])
        ->whereNumber('recepcion');
    Route::post('recepciones/{recepcion}/anular', [RecepcionController::class, 'anular'])->whereNumber('recepcion')->name('recepciones.anular');
    Route::get('recepciones/{recepcion}/pdf', [RecepcionController::class, 'pdf'])->whereNumber('recepcion')->name('recepciones.pdf');

    // El stock se consulta en Productos; la dirección antigua redirige conservando los filtros
    Route::get('stock', function (Request $request) {
        $filtros = collect($request->query())->except('estado')->all();
        if ($request->filled('estado')) {
            $filtros['stock'] = $request->query('estado');
        }

        return redirect()->route('almacen.productos.index', $filtros, 301);
    })->name('stock.index');
    Route::get('kardex', [KardexController::class, 'index'])->name('kardex.index');
    Route::get('lotes', [LoteController::class, 'index'])->name('lotes.index');
    Route::get('lotes/con-stock', [LoteController::class, 'conStock'])->name('lotes.con-stock');
    Route::post('lotes/{lote}/estado', [LoteController::class, 'estado'])->whereNumber('lote')->name('lotes.estado');

    Route::resource('transferencias', TransferenciaController::class)
        ->except(['destroy'])
        ->whereNumber('transferencia');
    Route::post('transferencias/{transferencia}/despachar', [TransferenciaController::class, 'despachar'])->whereNumber('transferencia')->name('transferencias.despachar');
    Route::post('transferencias/{transferencia}/recibir', [TransferenciaController::class, 'recibir'])->whereNumber('transferencia')->name('transferencias.recibir');
    Route::post('transferencias/{transferencia}/anular', [TransferenciaController::class, 'anular'])->whereNumber('transferencia')->name('transferencias.anular');
    Route::get('transferencias/{transferencia}/pdf', [TransferenciaController::class, 'pdf'])->whereNumber('transferencia')->name('transferencias.pdf');

    Route::get('ajustes/hoja-conteo', [AjusteController::class, 'hojaConteo'])->name('ajustes.hoja-conteo');
    Route::resource('ajustes', AjusteController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['ajustes' => 'ajuste'])
        ->whereNumber('ajuste');
    Route::post('ajustes/{ajuste}/aprobar', [AjusteController::class, 'aprobar'])->whereNumber('ajuste')->name('ajustes.aprobar');
    Route::post('ajustes/{ajuste}/anular', [AjusteController::class, 'anular'])->whereNumber('ajuste')->name('ajustes.anular');
    Route::get('ajustes/{ajuste}/pdf', [AjusteController::class, 'pdf'])->whereNumber('ajuste')->name('ajustes.pdf');
});
