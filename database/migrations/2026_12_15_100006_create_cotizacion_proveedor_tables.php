<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Cotización a proveedores: solicitud → proveedores invitados → cotizaciones → comparativo por ítem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_cotizacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->string('numero', 20)->unique();          // SC01-000001
            $table->date('fecha');
            $table->date('fecha_limite')->nullable();        // plazo de respuesta
            $table->foreignId('almacen_id')->constrained('almacenes')->restrictOnDelete();
            // BORRADOR, ENVIADA, EN_EVALUACION, ADJUDICADA, CERRADA, ANULADA
            $table->string('estado', 20)->default('BORRADOR');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();
        });

        Schema::create('solicitud_cotizacion_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_cotizacion')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->decimal('cantidad', 14, 3);
            $table->string('especificaciones')->nullable();
            $table->timestamps();
        });

        Schema::create('solicitud_cotizacion_proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_cotizacion')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('proveedor_contacto_id')->nullable()->constrained('proveedor_contactos')->nullOnDelete();
            $table->dateTime('enviado_at')->nullable();
            $table->string('token_respuesta', 64)->nullable()->unique(); // enlace para que el proveedor llene su oferta
            $table->string('estado', 20)->default('PENDIENTE');          // PENDIENTE, RESPONDIO, NO_RESPONDIO
            $table->timestamps();

            $table->unique(['solicitud_id', 'proveedor_id'], 'sol_cot_prov_unique');
        });

        Schema::create('cotizaciones_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_cotizacion')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->string('numero_proveedor', 30)->nullable();
            $table->date('fecha');
            $table->date('valida_hasta')->nullable();
            $table->foreignId('moneda_id')->constrained('monedas')->restrictOnDelete();
            $table->decimal('tipo_cambio', 10, 4)->default(1);
            $table->string('condicion_pago', 30)->nullable();  // CONTADO, CREDITO_30...
            $table->unsignedSmallInteger('dias_entrega')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('archivo')->nullable();             // PDF adjunto
            $table->timestamps();

            $table->unique(['solicitud_id', 'proveedor_id'], 'cot_prov_solicitud_proveedor_unique');
        });

        Schema::create('cotizacion_proveedor_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_id')->constrained('cotizaciones_proveedor')->cascadeOnDelete();
            $table->foreignId('solicitud_detalle_id')->constrained('solicitud_cotizacion_detalles')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('producto_presentacion_id')->constrained('producto_presentaciones')->restrictOnDelete();
            $table->decimal('cantidad_ofertada', 14, 3);
            $table->decimal('precio_unitario', 14, 6);
            $table->decimal('descuento_porcentaje', 5, 2)->default(0);
            $table->decimal('bonificacion', 14, 3)->default(0);     // unidades sin costo
            $table->decimal('precio_efectivo', 14, 6)->nullable();  // por unidad mínima, en moneda base
            $table->date('fecha_vencimiento_ofertada')->nullable();
            $table->unsignedSmallInteger('dias_entrega')->nullable();
            $table->boolean('disponible')->default(true);
            $table->boolean('seleccionado')->default(false);        // ganador del ítem
            $table->string('motivo_seleccion')->nullable();
            $table->timestamps();

            $table->unique(['cotizacion_id', 'solicitud_detalle_id'], 'cot_prov_det_item_unique');
            $table->index(['solicitud_detalle_id', 'seleccionado'], 'cot_prov_det_seleccion_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cotizacion_proveedor_detalles');
        Schema::dropIfExists('cotizaciones_proveedor');
        Schema::dropIfExists('solicitud_cotizacion_proveedores');
        Schema::dropIfExists('solicitud_cotizacion_detalles');
        Schema::dropIfExists('solicitudes_cotizacion');
    }
};
