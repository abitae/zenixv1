<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Ventas: pedidos/cotizaciones de venta y comprobantes de venta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos_venta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->dateTime('fecha');
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('cliente_direccion_id')->nullable()->constrained('cliente_direcciones')->nullOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('vendedores')->nullOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->foreignId('lista_precio_id')->nullable()->constrained('listas_precio')->nullOnDelete();
            $table->string('tipo', 20)->default('PEDIDO');   // COTIZACION, PEDIDO
            $table->date('valido_hasta')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('estado', 20)->default('BORRADOR'); // BORRADOR, APROBADO, FACTURADO, VENCIDO, ANULADO
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['vendedor_id', 'estado']);
        });

        Schema::create('pedido_venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos_venta')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->decimal('precio_unitario', 14, 6);
            $table->decimal('descuento', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });

        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('tipo_comprobante', 20);          // FACTURA, BOLETA, NOTA_CREDITO, NOTA_VENTA
            $table->string('serie', 10);
            $table->unsignedInteger('numero');
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos_venta')->nullOnDelete();
            $table->foreignId('venta_referencia_id')->nullable()->constrained('ventas')->restrictOnDelete();
            $table->string('motivo_nota', 2)->nullable();    // SUNAT catálogo 09
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('cliente_direccion_id')->nullable()->constrained('cliente_direcciones')->nullOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('vendedores')->nullOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->dateTime('fecha_emision');
            $table->date('fecha_vencimiento')->nullable();
            $table->string('condicion_pago', 10)->default('CONTADO'); // CONTADO, CREDITO
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1);
            $table->decimal('op_gravada', 14, 2)->default(0);
            $table->decimal('op_exonerada', 14, 2)->default(0);
            $table->decimal('op_inafecta', 14, 2)->default(0);
            $table->decimal('descuento', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('saldo', 14, 2)->default(0);     // pendiente de cobro
            $table->decimal('costo_total', 14, 2)->default(0);
            $table->string('estado', 20)->default('EMITIDA');        // EMITIDA, ANULADA
            $table->string('estado_pago', 20)->default('PENDIENTE'); // PENDIENTE, PARCIAL, PAGADO
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->unique(['tipo_comprobante', 'serie', 'numero'], 'ventas_comprobante_unique');
            $table->index(['cliente_id', 'estado_pago']);
            $table->index(['vendedor_id', 'fecha_emision']);
            $table->index('fecha_emision');
        });

        Schema::create('venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete(); // asignado por FEFO
            $table->decimal('cantidad', 14, 3);              // en la presentación
            $table->decimal('factor', 14, 3)->default(1);
            $table->decimal('cantidad_unidades', 14, 3);     // cantidad × factor
            $table->decimal('precio_unitario', 14, 6);
            $table->decimal('descuento', 14, 2)->default(0);
            $table->string('tipo_afectacion_igv', 2)->default('10');
            $table->decimal('costo_unitario', 14, 6);        // por unidad mínima, congelado al vender
            $table->decimal('subtotal', 14, 2);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_detalles');
        Schema::dropIfExists('ventas');
        Schema::dropIfExists('pedido_venta_detalles');
        Schema::dropIfExists('pedidos_venta');
    }
};
