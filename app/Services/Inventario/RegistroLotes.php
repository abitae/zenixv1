<?php

namespace App\Services\Inventario;

use App\Models\Inventario\Lote;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Busca o crea el lote de un producto al ingresar mercadería. Un mismo número de lote no puede tener dos vencimientos.
 */
class RegistroLotes
{
    /** Estado con el que entran los lotes nuevos (se pueden poner en cuarentena desde Almacén › Lotes). */
    public const ESTADO_INICIAL = 'LIBERADO';

    /**
     * @param  string  $campoError  Clave del error de validación para el vencimiento (items.N.fecha_vencimiento)
     */
    public function obtener(int $productoId, string $numeroLote, string $vencimiento, ?int $proveedorId, string $campoError): Lote
    {
        $numero = mb_strtoupper(trim($numeroLote));
        $lote = Lote::query()->where('producto_id', $productoId)->where('numero_lote', $numero)->first();

        if ($lote) {
            if ($lote->fecha_vencimiento->toDateString() !== Carbon::parse($vencimiento)->toDateString()) {
                throw ValidationException::withMessages([
                    $campoError => "El lote {$numero} ya existe con vencimiento {$lote->fecha_vencimiento->format('d/m/Y')}.",
                ]);
            }

            return $lote;
        }

        return Lote::create([
            'producto_id' => $productoId,
            'numero_lote' => $numero,
            'fecha_vencimiento' => $vencimiento,
            'estado' => self::ESTADO_INICIAL,
            'proveedor_id' => $proveedorId,
        ]);
    }
}
