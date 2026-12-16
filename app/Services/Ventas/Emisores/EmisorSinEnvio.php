<?php

namespace App\Services\Ventas\Emisores;

use App\Contracts\EmisorElectronico;
use App\Models\Ventas\Venta;

/** Emisión interna sin envío a SUNAT: el comprobante vale con su serie, número y PDF. */
class EmisorSinEnvio implements EmisorElectronico
{
    public function emitir(Venta $venta): void {}

    public function anular(Venta $venta): void {}
}
