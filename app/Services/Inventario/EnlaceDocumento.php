<?php

namespace App\Services\Inventario;

use App\Models\Ventas\Venta;
use Illuminate\Support\Facades\Route;

/** Página del documento que originó un movimiento de kardex (si el módulo tiene una). */
class EnlaceDocumento
{
    public static function url(?string $tipo, ?int $id): ?string
    {
        $ruta = match ($tipo) {
            'compra' => 'compras.comprobantes.show',
            'recepcion' => 'almacen.recepciones.show',
            'transferencia' => 'almacen.transferencias.show',
            'ajuste_inventario' => 'almacen.ajustes.show',
            // Comprobantes y notas de crédito comparten el tipo «venta» pero no la página
            'venta' => $id && Venta::query()->whereKey($id)->value('tipo_comprobante') === 'NOTA_CREDITO'
                ? 'ventas.notas_credito.show'
                : 'ventas.comprobantes.show',
            default => null,
        };

        return $ruta && $id && Route::has($ruta) ? route($ruta, $id) : null;
    }
}
