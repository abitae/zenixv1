<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recepción de mercadería (nota de ingreso): el almacén recibe la orden de compra y el stock entra en ese momento.
 * El comprobante de compra que se registra después se vincula a lo recibido y ya no mueve stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recepciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->date('fecha');
            $table->foreignId('orden_compra_id')->constrained('ordenes_compra')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            $table->string('guia_remision', 30)->nullable();
            $table->string('estado', 20)->default('REGISTRADA');               // REGISTRADA, ANULADA
            $table->string('estado_facturacion', 20)->default('PENDIENTE');    // PENDIENTE, PARCIAL, FACTURADA
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['proveedor_id', 'estado_facturacion']);
            $table->index('fecha');
        });

        Schema::create('recepcion_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recepcion_id')->constrained('recepciones')->cascadeOnDelete();
            $table->foreignId('orden_compra_detalle_id')->constrained('orden_compra_detalles')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);                 // en la presentación
            $table->decimal('bonificacion', 14, 3)->default(0);
            $table->decimal('factor', 14, 3)->default(1);
            $table->decimal('cantidad_unidades', 14, 3);        // (cantidad + bonificación) × factor
            $table->decimal('costo_unitario', 14, 6);           // por unidad mínima, en moneda base, al precio de la OC
            $table->decimal('cantidad_facturada', 14, 3)->default(0);
            $table->timestamps();
        });

        Schema::table('compras', function (Blueprint $table) {
            // false: el comprobante factura una recepción y no mueve stock
            $table->boolean('ingresa_stock')->default(true)->after('orden_compra_id');
        });

        Schema::table('compra_detalles', function (Blueprint $table) {
            $table->foreignId('recepcion_detalle_id')->nullable()->after('orden_compra_detalle_id')
                ->constrained('recepcion_detalles')->nullOnDelete();
        });

        // Serie global de la nota de ingreso
        if (Schema::hasTable('series') && ! DB::table('series')->where('tipo_documento', 'NOTA_INGRESO')->exists()) {
            DB::table('series')->insert([
                'tipo_documento' => 'NOTA_INGRESO',
                'serie' => 'NI01',
                'correlativo' => 0,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('compra_detalles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recepcion_detalle_id');
        });
        Schema::table('compras', function (Blueprint $table) {
            $table->dropColumn('ingresa_stock');
        });
        Schema::dropIfExists('recepcion_detalles');
        Schema::dropIfExists('recepciones');
        DB::table('series')->where('tipo_documento', 'NOTA_INGRESO')->delete();
    }
};
