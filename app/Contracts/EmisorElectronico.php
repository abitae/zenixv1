<?php

namespace App\Contracts;

use App\Models\Ventas\Venta;

/**
 * Punto de extensión para la facturación electrónica (SUNAT u OSE). Se invoca dentro de la transacción de emisión,
 * después de registrar el comprobante y su salida de inventario. La implementación por defecto no envía nada.
 */
interface EmisorElectronico
{
    public function emitir(Venta $venta): void;

    public function anular(Venta $venta): void;
}
