<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Comisiones: reglas por vendedor/categoría/laboratorio/producto, comisiones y liquidaciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_comision', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendedor_id')->nullable()->constrained('vendedores')->cascadeOnDelete(); // null = todos
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->cascadeOnDelete();
            $table->foreignId('laboratorio_id')->nullable()->constrained('laboratorios')->cascadeOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained('productos')->cascadeOnDelete();
            $table->decimal('porcentaje', 5, 2);
            $table->unsignedSmallInteger('prioridad')->default(0);
            $table->date('vigente_desde')->nullable();
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('liquidaciones_comision', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->nullable()->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->foreignId('vendedor_id')->constrained('vendedores')->restrictOnDelete();
            $table->date('periodo_desde');
            $table->date('periodo_hasta');
            $table->decimal('total_ventas', 14, 2)->default(0);
            $table->decimal('total_comision', 14, 2)->default(0);
            $table->decimal('ajustes', 14, 2)->default(0);   // bonos o descuentos
            $table->decimal('total_pagar', 14, 2)->default(0);
            $table->string('estado', 20)->default('BORRADOR'); // BORRADOR, APROBADA, PAGADA
            $table->date('fecha_pago')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('comisiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendedor_id')->constrained('vendedores')->restrictOnDelete();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('venta_detalle_id')->nullable()->constrained('venta_detalles')->restrictOnDelete();
            $table->foreignId('cobro_aplicacion_id')->nullable()->constrained('cobro_aplicaciones')->restrictOnDelete();
            $table->foreignId('regla_comision_id')->nullable()->constrained('reglas_comision')->nullOnDelete();
            $table->decimal('base_calculo', 14, 2);
            $table->decimal('porcentaje', 5, 2);
            $table->decimal('monto', 14, 2);                 // negativo si es ajuste por anulación
            $table->string('estado', 20)->default('PENDIENTE'); // PENDIENTE, LIQUIDADA, ANULADA
            $table->foreignId('liquidacion_id')->nullable()->constrained('liquidaciones_comision')->nullOnDelete();
            $table->timestamps();

            $table->index(['vendedor_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comisiones');
        Schema::dropIfExists('liquidaciones_comision');
        Schema::dropIfExists('reglas_comision');
    }
};
