<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Configuración: monedas, tipo de cambio, datos de la empresa y parámetros.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monedas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 3)->unique();          // PEN, USD
            $table->string('nombre', 50);
            $table->string('simbolo', 5);                   // S/, $
            $table->boolean('es_base')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('tipos_cambio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->date('fecha');
            $table->decimal('compra', 10, 4);
            $table->decimal('venta', 10, 4);
            $table->timestamps();

            $table->unique(['moneda_id', 'fecha'], 'tipos_cambio_moneda_fecha_unique');
        });

        // Tabla singleton (una sola fila, id = 1)
        Schema::create('empresa', function (Blueprint $table) {
            $table->id();
            $table->string('ruc', 11)->unique();
            $table->string('razon_social');
            $table->string('nombre_comercial')->nullable();
            $table->string('direccion_fiscal')->nullable();
            $table->string('ubigeo', 6)->nullable();
            $table->string('departamento', 100)->nullable();
            $table->string('provincia', 100)->nullable();
            $table->string('distrito', 100)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('celular', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('web')->nullable();

            // Identidad visual
            $table->string('logo')->nullable();              // sistema y PDF A4
            $table->string('logo_ticket')->nullable();       // ticketera 80 mm
            $table->string('isotipo')->nullable();           // favicon / ícono
            $table->string('color_primario', 7)->nullable(); // #RRGGBB

            // Datos legales y sanitarios
            $table->string('representante_legal')->nullable();
            $table->string('dni_representante', 15)->nullable();
            $table->string('autorizacion_digemid')->nullable();
            $table->string('director_tecnico')->nullable();
            $table->string('colegiatura_director', 20)->nullable();

            // Parámetros generales
            $table->foreignId('moneda_id')->nullable()->constrained('monedas')->nullOnDelete();
            $table->decimal('igv_porcentaje', 5, 2)->default(18.00);
            $table->string('metodo_costeo', 30)->default('PROMEDIO_PONDERADO'); // PROMEDIO_PONDERADO, FIFO
            $table->unsignedSmallInteger('dias_alerta_vencimiento')->default(90);
            $table->unsignedTinyInteger('decimales_precio')->default(2);
            $table->boolean('permitir_stock_negativo')->default(false);
            $table->boolean('permitir_vender_bajo_costo')->default(false);
            $table->text('pie_comprobante')->nullable();
            $table->json('cuentas_bancarias')->nullable();   // [{banco, cuenta, cci, moneda}]
            $table->string('zona_horaria', 50)->default('America/Lima');
            $table->timestamps();
        });

        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('grupo', 50);                    // ventas, compras, inventario, correo, impresion
            $table->string('clave', 100)->unique();         // grupo.clave
            $table->text('valor')->nullable();
            $table->string('tipo', 10)->default('string');  // string, int, bool, json
            $table->string('descripcion')->nullable();
            $table->timestamps();

            $table->index('grupo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones');
        Schema::dropIfExists('empresa');
        Schema::dropIfExists('tipos_cambio');
        Schema::dropIfExists('monedas');
    }
};
