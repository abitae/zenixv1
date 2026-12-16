<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Almacenes, almacenes permitidos por usuario, series/correlativos y campos extra de users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('almacenes', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre');
            $table->string('direccion')->nullable();
            $table->string('ubigeo', 6)->nullable();
            $table->string('codigo_establecimiento', 4)->nullable(); // anexo SUNAT
            $table->foreignId('responsable_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('es_principal')->default(false);
            $table->boolean('permite_venta')->default(true);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('almacen_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('almacen_id')->constrained('almacenes')->cascadeOnDelete();

            $table->primary(['user_id', 'almacen_id']);
        });

        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('almacen_id')->nullable()->constrained('almacenes')->restrictOnDelete();
            // FACTURA, BOLETA, NOTA_CREDITO, NOTA_VENTA, PEDIDO, ORDEN_COMPRA,
            // SOLICITUD_COTIZACION, TRANSFERENCIA, AJUSTE, COBRO, PAGO, LIQUIDACION_COMISION
            $table->string('tipo_documento', 30);
            $table->string('serie', 10);                     // F001, B001, OC01...
            $table->unsignedInteger('correlativo')->default(0); // último número usado
            $table->boolean('es_electronico')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['tipo_documento', 'serie'], 'series_tipo_serie_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar')->nullable()->after('password');
            $table->boolean('activo')->default(true)->after('avatar');
            $table->foreignId('almacen_defecto_id')->nullable()->after('activo')
                ->constrained('almacenes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('almacen_defecto_id');
            $table->dropColumn(['avatar', 'activo']);
        });

        Schema::dropIfExists('series');
        Schema::dropIfExists('almacen_user');
        Schema::dropIfExists('almacenes');
    }
};
