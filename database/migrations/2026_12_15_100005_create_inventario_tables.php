<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Inventario: lotes, stock por lote y almacén, kardex, transferencias y ajustes.
 * Todas las cantidades están en la unidad mínima del producto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->string('numero_lote', 50);
            $table->date('fecha_fabricacion')->nullable();
            $table->date('fecha_vencimiento');
            $table->string('estado', 20)->default('LIBERADO'); // CUARENTENA, LIBERADO, BLOQUEADO, VENCIDO
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores')->nullOnDelete();
            $table->timestamps();

            $table->unique(['producto_id', 'numero_lote'], 'lotes_producto_lote_unique');
            $table->index(['fecha_vencimiento', 'estado']);
        });

        Schema::create('stock_lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete(); // desnormalizado
            $table->decimal('cantidad', 14, 3)->default(0);
            $table->decimal('cantidad_reservada', 14, 3)->default(0);
            $table->decimal('costo_unitario', 14, 6)->default(0);
            $table->timestamps();

            $table->unique(['almacen_id', 'lote_id'], 'stock_lotes_almacen_lote_unique');
            $table->index(['producto_id', 'almacen_id']);
        });

        Schema::create('kardex', function (Blueprint $table) {
            $table->id();
            $table->dateTime('fecha');
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            // INVENTARIO_INICIAL, COMPRA, VENTA, DEVOLUCION_CLIENTE, DEVOLUCION_PROVEEDOR,
            // TRANSF_SALIDA, TRANSF_ENTRADA, AJUSTE_ENTRADA, AJUSTE_SALIDA, ANULACION
            $table->string('tipo_movimiento', 30);
            $table->nullableMorphs('documento');             // documento_type, documento_id
            $table->string('documento_ref', 30)->nullable(); // F001-000123
            $table->decimal('cantidad_entrada', 14, 3)->default(0);
            $table->decimal('cantidad_salida', 14, 3)->default(0);
            $table->decimal('saldo_cantidad', 14, 3);        // saldo producto-almacén
            $table->decimal('saldo_lote', 14, 3);            // saldo del lote en el almacén
            $table->decimal('costo_unitario', 14, 6);
            $table->decimal('costo_total', 14, 2);
            $table->decimal('costo_promedio', 14, 6);
            $table->decimal('saldo_valorizado', 14, 2);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['producto_id', 'almacen_id', 'fecha', 'id'], 'kardex_producto_almacen_fecha_index');
            $table->index(['lote_id', 'almacen_id']);
        });

        Schema::create('transferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->dateTime('fecha');
            $table->foreignId('almacen_origen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('almacen_destino_id')->constrained('almacenes')->restrictOnDelete();
            $table->string('estado', 20)->default('BORRADOR'); // BORRADOR, EN_TRANSITO, RECIBIDA, ANULADA
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recibido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recibido_at')->nullable();
            $table->string('observacion')->nullable();
            $table->timestamps();
        });

        Schema::create('transferencia_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transferencia_id')->constrained('transferencias')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->decimal('cantidad_recibida', 14, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('ajustes_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->dateTime('fecha');
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            // INVENTARIO_INICIAL, INVENTARIO_FISICO, MERMA, VENCIDO, ROTURA, MUESTRA_MEDICA, OTRO
            $table->string('motivo', 30);
            $table->string('estado', 20)->default('BORRADOR'); // BORRADOR, APROBADO, ANULADO
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('aprobado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();
        });

        Schema::create('ajuste_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ajuste_id')->constrained('ajustes_inventario')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->decimal('cantidad_sistema', 14, 3);
            $table->decimal('cantidad_fisica', 14, 3);
            $table->decimal('diferencia', 14, 3);
            $table->decimal('costo_unitario', 14, 6);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajuste_detalles');
        Schema::dropIfExists('ajustes_inventario');
        Schema::dropIfExists('transferencia_detalles');
        Schema::dropIfExists('transferencias');
        Schema::dropIfExists('kardex');
        Schema::dropIfExists('stock_lotes');
        Schema::dropIfExists('lotes');
    }
};
