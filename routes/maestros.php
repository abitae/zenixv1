<?php

use App\Http\Controllers\Maestros\AlmacenController;
use App\Http\Controllers\Maestros\CategoriaController;
use App\Http\Controllers\Maestros\ClienteController;
use App\Http\Controllers\Maestros\EmpresaController;
use App\Http\Controllers\Maestros\FormaFarmaceuticaController;
use App\Http\Controllers\Maestros\LaboratorioController;
use App\Http\Controllers\Maestros\ListaPrecioController;
use App\Http\Controllers\Maestros\MetodoPagoController;
use App\Http\Controllers\Maestros\MonedaController;
use App\Http\Controllers\Maestros\ProductoController;
use App\Http\Controllers\Maestros\ProveedorController;
use App\Http\Controllers\Maestros\SerieController;
use App\Http\Controllers\Maestros\UnidadMedidaController;
use App\Http\Controllers\Maestros\VendedorController;
use App\Http\Middleware\AccesoMaestros;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tablas maestras
|--------------------------------------------------------------------------
| Cada mantenimiento expone index (listado), store, update y destroy.
*/

Route::middleware(['auth', 'verified', AccesoMaestros::class])->group(function () {
    $mantenimientos = [
        // Configuración
        'configuracion/sucursales' => AlmacenController::class,
        'configuracion/series' => SerieController::class,
        'configuracion/monedas' => MonedaController::class,
        'configuracion/metodos-pago' => MetodoPagoController::class,
        // Almacén: catálogo de productos y sus tablas
        'almacen/productos' => ProductoController::class,
        'almacen/categorias' => CategoriaController::class,
        'almacen/laboratorios' => LaboratorioController::class,
        'almacen/unidades-medida' => UnidadMedidaController::class,
        'almacen/formas-farmaceuticas' => FormaFarmaceuticaController::class,
        'almacen/listas-precio' => ListaPrecioController::class,
        // Terceros
        'terceros/clientes' => ClienteController::class,
        'terceros/proveedores' => ProveedorController::class,
        'terceros/vendedores' => VendedorController::class,
    ];

    foreach ($mantenimientos as $uri => $controlador) {
        $nombre = str_replace(['/', '-'], ['.', '_'], $uri);
        Route::get($uri, [$controlador, 'index'])->name("{$nombre}.index");
        if (str_starts_with($uri, 'terceros/')) {
            Route::get("{$uri}/{id}/ficha", [$controlador, 'ficha'])->whereNumber('id')->name("{$nombre}.ficha");
        }
        Route::post($uri, [$controlador, 'store'])->name("{$nombre}.store");
        Route::put("{$uri}/{id}", [$controlador, 'update'])->whereNumber('id')->name("{$nombre}.update");
        Route::delete("{$uri}/{id}", [$controlador, 'destroy'])->whereNumber('id')->name("{$nombre}.destroy");
    }

    Route::get('almacen/productos/{id}', [ProductoController::class, 'show'])->whereNumber('id')->name('almacen.productos.show');

    Route::get('configuracion/empresa', [EmpresaController::class, 'edit'])->name('configuracion.empresa.edit');
    // POST para permitir la subida de logotipos (multipart)
    Route::post('configuracion/empresa', [EmpresaController::class, 'update'])->name('configuracion.empresa.update');
});
