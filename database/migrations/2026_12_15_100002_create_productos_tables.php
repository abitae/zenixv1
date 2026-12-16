<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Maestros de productos y precios.
 * El stock se maneja siempre en la unidad mínima del producto (presentación con factor 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('laboratorios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('pais', 100)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('unidades_medida', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 10)->unique();          // SUNAT: NIU, BX...
            $table->string('nombre', 50);                    // unidad, caja, blíster, frasco
            $table->timestamps();
        });

        Schema::create('formas_farmaceuticas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();         // tableta, jarabe, inyectable...
            $table->timestamps();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('codigo_digemid', 30)->nullable();
            $table->string('nombre');
            $table->string('principio_activo')->nullable();
            $table->string('concentracion', 100)->nullable();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->foreignId('laboratorio_id')->nullable()->constrained('laboratorios')->nullOnDelete();
            $table->foreignId('forma_farmaceutica_id')->nullable()->constrained('formas_farmaceuticas')->nullOnDelete();
            $table->foreignId('unidad_minima_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->string('registro_sanitario', 50)->nullable();
            $table->date('vencimiento_registro')->nullable();
            $table->string('tipo_afectacion_igv', 2)->default('10');           // 10 gravado, 20 exonerado, 30 inafecto
            $table->string('condicion_venta', 20)->default('LIBRE');           // LIBRE, RECETA, RECETA_RETENIDA
            $table->boolean('controlado')->default(false);
            $table->string('condicion_almacenamiento', 20)->default('AMBIENTE'); // AMBIENTE, REFRIGERADO, CONGELADO
            $table->decimal('temperatura_min', 5, 2)->nullable();
            $table->decimal('temperatura_max', 5, 2)->nullable();
            $table->decimal('stock_minimo', 14, 3)->default(0);
            $table->decimal('stock_maximo', 14, 3)->nullable();
            $table->string('imagen')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('nombre');
            $table->index('principio_activo');
        });

        Schema::create('producto_presentaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('unidad_medida_id')->constrained('unidades_medida')->restrictOnDelete();
            $table->string('nombre', 100);                   // Caja x 100, Blíster x 10, Unidad
            $table->decimal('factor', 14, 3)->default(1);    // unidades mínimas que contiene
            $table->string('codigo_barras', 50)->nullable()->unique();
            $table->decimal('precio_venta', 14, 6)->default(0);
            $table->boolean('es_compra')->default(false);
            $table->boolean('es_venta')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['producto_id', 'unidad_medida_id', 'factor'], 'prod_pres_unidad_factor_unique');
        });

        Schema::create('listas_precio', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);                   // Público, Farmacias, Clínicas, Mayorista
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->boolean('es_defecto')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('lista_precio_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lista_precio_id')->constrained('listas_precio')->cascadeOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->cascadeOnDelete();
            $table->decimal('precio', 14, 6);
            $table->decimal('precio_minimo', 14, 6)->nullable(); // tope de descuento del vendedor
            $table->timestamps();

            $table->unique(['lista_precio_id', 'producto_presentacion_id'], 'lista_precio_pres_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_precio_detalles');
        Schema::dropIfExists('listas_precio');
        Schema::dropIfExists('producto_presentaciones');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('formas_farmaceuticas');
        Schema::dropIfExists('unidades_medida');
        Schema::dropIfExists('laboratorios');
        Schema::dropIfExists('categorias');
    }
};
