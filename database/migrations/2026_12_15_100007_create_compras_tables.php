<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Compras: órdenes de compra y comprobantes de compra (facturas, notas de crédito/débito).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordenes_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();          // OC01-000001
            $table->date('fecha');
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('solicitud_cotizacion_id')->nullable()->constrained('solicitudes_cotizacion')->nullOnDelete();
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1);
            $table->string('condicion_pago', 30)->nullable();
            $table->date('fecha_entrega')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('estado', 20)->default('BORRADOR'); // BORRADOR, APROBADA, PARCIAL, RECIBIDA, ANULADA
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('aprobado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['proveedor_id', 'estado']);
        });

        Schema::create('orden_compra_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_compra_id')->constrained('ordenes_compra')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->foreignId('cotizacion_detalle_id')->nullable()->constrained('cotizacion_proveedor_detalles')->nullOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->decimal('cantidad_recibida', 14, 3)->default(0);
            $table->decimal('precio_unitario', 14, 6);
            $table->decimal('descuento', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });

        Schema::create('compras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('orden_compra_id')->nullable()->constrained('ordenes_compra')->nullOnDelete();
            $table->string('tipo_comprobante', 20);          // FACTURA, BOLETA, NOTA_CREDITO, NOTA_DEBITO
            $table->string('serie', 10);
            $table->string('numero', 20);
            $table->foreignId('compra_referencia_id')->nullable()->constrained('compras')->restrictOnDelete();
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento_pago')->nullable();
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('saldo', 14, 2)->default(0);     // pendiente de pago
            $table->string('estado', 20)->default('REGISTRADA');     // REGISTRADA, ANULADA
            $table->string('estado_pago', 20)->default('PENDIENTE'); // PENDIENTE, PARCIAL, PAGADO
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->unique(['proveedor_id', 'tipo_comprobante', 'serie', 'numero'], 'compras_comprobante_unique');
            $table->index(['proveedor_id', 'estado_pago']);
            $table->index('fecha_emision');
        });

        Schema::create('compra_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compra_id')->constrained('compras')->cascadeOnDelete();
            $table->foreignId('orden_compra_detalle_id')->nullable()->constrained('orden_compra_detalles')->nullOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->foreignId('lote_id')->nullable()->constrained('lotes')->restrictOnDelete();
            $table->string('numero_lote', 50)->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('cantidad', 14, 3);              // en la presentación
            $table->decimal('factor', 14, 3)->default(1);
            $table->decimal('cantidad_unidades', 14, 3);     // cantidad × factor
            $table->decimal('bonificacion', 14, 3)->default(0);
            $table->decimal('precio_unitario', 14, 6);
            $table->decimal('descuento', 14, 2)->default(0);
            $table->decimal('costo_unitario', 14, 6);        // por unidad mínima, con bonif., en moneda base
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compra_detalles');
        Schema::dropIfExists('compras');
        Schema::dropIfExists('orden_compra_detalles');
        Schema::dropIfExists('ordenes_compra');
    }
};
