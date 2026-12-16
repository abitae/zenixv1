<?php

namespace App\Services;

use App\Models\Configuracion\Serie;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Asigna el siguiente número de una serie de documentos de forma segura ante concurrencia.
 * Debe llamarse dentro de una transacción para que el bloqueo dure hasta el commit.
 */
class Numerador
{
    /**
     * @return array{0: Serie, 1: string} La serie usada y el número completo (SC01-000123).
     */
    public function siguiente(string $tipoDocumento, ?int $almacenId = null): array
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('La numeración de documentos debe hacerse dentro de una transacción.');
        }

        $serie = Serie::query()
            ->deTipo($tipoDocumento)
            ->where('activo', true)
            ->when($almacenId, fn ($q) => $q->where('almacen_id', $almacenId), fn ($q) => $q->whereNull('almacen_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        // Si la sucursal no tiene serie propia, se usa la serie global de la empresa
        if (! $serie && $almacenId) {
            return $this->siguiente($tipoDocumento);
        }

        if (! $serie) {
            throw new RuntimeException("No hay una serie activa para el documento {$tipoDocumento}. Créela en Configuración › Series.");
        }

        $serie->increment('correlativo');

        return [$serie, $serie->serie.'-'.str_pad((string) $serie->correlativo, 6, '0', STR_PAD_LEFT)];
    }
}
