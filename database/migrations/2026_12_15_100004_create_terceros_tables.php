<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Terceros: proveedores, clientes y vendedores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_documento', 5)->default('RUC');  // RUC, DNI, CE
            $table->string('numero_documento', 15)->unique();
            $table->string('razon_social');
            $table->string('nombre_comercial')->nullable();
            $table->string('direccion')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->foreignId('moneda_id')->nullable()->constrained('monedas')->nullOnDelete();
            $table->unsignedSmallInteger('dias_credito')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('proveedor_contactos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('nombre');
            $table->string('cargo', 100)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();             // recibe solicitudes de cotización
            $table->boolean('principal')->default(false);
            $table->timestamps();
        });

        Schema::create('proveedor_productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->string('codigo_proveedor', 50)->nullable();
            $table->decimal('ultimo_precio', 14, 6)->nullable();
            $table->date('fecha_ultimo_precio')->nullable();
            $table->boolean('preferido')->default(false);
            $table->timestamps();

            $table->unique(['proveedor_id', 'producto_id'], 'proveedor_producto_unique');
        });

        Schema::create('vendedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('codigo', 20)->unique();
            $table->string('nombres');
            $table->string('numero_documento', 15)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->decimal('comision_porcentaje', 5, 2)->default(0);
            $table->string('base_comision', 20)->default('VENTA_NETA'); // VENTA_NETA, COBRADO, UTILIDAD
            $table->decimal('meta_mensual', 14, 2)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_documento', 5)->default('RUC');  // RUC, DNI, CE
            $table->string('numero_documento', 15)->unique();
            $table->string('razon_social');
            $table->string('tipo_cliente', 20)->default('FARMACIA'); // FARMACIA, BOTICA, CLINICA, HOSPITAL, DISTRIBUIDOR, PUBLICO
            $table->string('autorizacion_digemid')->nullable();
            $table->string('direccion_fiscal')->nullable();
            $table->string('ubigeo', 6)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->foreignId('lista_precio_id')->nullable()->constrained('listas_precio')->nullOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('vendedores')->nullOnDelete();
            $table->string('condicion_pago', 10)->default('CONTADO'); // CONTADO, CREDITO
            $table->decimal('limite_credito', 14, 2)->default(0);
            $table->unsignedSmallInteger('dias_credito')->default(0);
            $table->boolean('bloqueado')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('razon_social');
        });

        Schema::create('cliente_direcciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('nombre', 100);                   // Local Miraflores
            $table->string('direccion');
            $table->string('ubigeo', 6)->nullable();
            $table->string('contacto')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->boolean('principal')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_direcciones');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('vendedores');
        Schema::dropIfExists('proveedor_productos');
        Schema::dropIfExists('proveedor_contactos');
        Schema::dropIfExists('proveedores');
    }
};
