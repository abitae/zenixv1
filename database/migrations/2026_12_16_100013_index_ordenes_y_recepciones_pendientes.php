<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_compra', function (Blueprint $table) {
            $table->index(['fecha', 'id'], 'ordenes_compra_fecha_id_idx');
        });
        Schema::table('recepciones', function (Blueprint $table) {
            $table->index(['orden_compra_id', 'estado', 'estado_facturacion'], 'recepciones_orden_estados_idx');
        });
    }

    public function down(): void
    {
        Schema::table('recepciones', function (Blueprint $table) {
            $table->dropIndex('recepciones_orden_estados_idx');
        });
        Schema::table('ordenes_compra', function (Blueprint $table) {
            $table->dropIndex('ordenes_compra_fecha_id_idx');
        });
    }
};
