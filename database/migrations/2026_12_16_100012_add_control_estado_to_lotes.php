<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién cambió el estado de un lote (cuarentena, liberado, bloqueado), cuándo y por qué.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lotes', function (Blueprint $table) {
            $table->string('motivo_estado', 150)->nullable()->after('estado');
            $table->foreignId('estado_actualizado_por')->nullable()->after('motivo_estado')->constrained('users')->nullOnDelete();
            $table->dateTime('estado_actualizado_at')->nullable()->after('estado_actualizado_por');
        });
    }

    public function down(): void
    {
        Schema::table('lotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('estado_actualizado_por');
            $table->dropColumn(['motivo_estado', 'estado_actualizado_at']);
        });
    }
};
