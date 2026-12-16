<?php

namespace App\Console\Commands;

use App\Models\Inventario\Lote;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Marca como VENCIDO los lotes cuya fecha de vencimiento ya pasó (se programa a diario).
 */
#[Signature('inventario:marcar-vencidos')]
#[Description('Marca como vencidos los lotes cuya fecha de vencimiento ya pasó')]
class MarcarLotesVencidos extends Command
{
    public function handle(): int
    {
        $cantidad = Lote::query()
            ->where('estado', '!=', 'VENCIDO')
            ->whereDate('fecha_vencimiento', '<', now()->toDateString())
            ->update([
                'estado' => 'VENCIDO',
                'motivo_estado' => 'Vencido automáticamente',
                'estado_actualizado_por' => null,
                'estado_actualizado_at' => now(),
            ]);

        $this->info("Lotes marcados como vencidos: {$cantidad}");

        return self::SUCCESS;
    }
}
