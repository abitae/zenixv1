<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Tesorería: cobros a clientes y pagos a proveedores, aplicados a comprobantes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metodos_pago', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 50)->unique();          // EFECTIVO, TRANSFERENCIA, YAPE, PLIN, TARJETA, CHEQUE
            $table->boolean('requiere_referencia')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('cobros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->date('fecha');
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('vendedores')->nullOnDelete(); // quién cobró
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago')->restrictOnDelete();
            $table->string('referencia', 50)->nullable();    // n° de operación
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1);
            $table->decimal('monto', 14, 2);
            $table->string('estado', 20)->default('REGISTRADO'); // REGISTRADO, ANULADO
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['cliente_id', 'fecha']);
        });

        Schema::create('cobro_aplicaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cobro_id')->constrained('cobros')->cascadeOnDelete();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->decimal('monto', 14, 2);
            $table->timestamps();
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->date('fecha');
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('metodo_pago_id')->constrained('metodos_pago')->restrictOnDelete();
            $table->string('referencia', 50)->nullable();
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1);
            $table->decimal('monto', 14, 2);
            $table->string('estado', 20)->default('REGISTRADO'); // REGISTRADO, ANULADO
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['proveedor_id', 'fecha']);
        });

        Schema::create('pago_aplicaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pago_id')->constrained('pagos')->cascadeOnDelete();
            $table->foreignId('compra_id')->constrained('compras')->restrictOnDelete();
            $table->decimal('monto', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pago_aplicaciones');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('cobro_aplicaciones');
        Schema::dropIfExists('cobros');
        Schema::dropIfExists('metodos_pago');
    }
};
