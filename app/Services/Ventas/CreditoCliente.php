<?php

namespace App\Services\Ventas;

use App\Models\Configuracion\Configuracion;
use App\Models\Configuracion\Moneda;
use App\Models\Terceros\Cliente;
use Illuminate\Validation\ValidationException;

/**
 * Control de crédito al vender: el cliente bloqueado no compra a crédito salvo que la configuración lo permita,
 * y el límite se controla solo en PEN (deuda emitida + importe nuevo). En otras monedas no se convierte.
 */
class CreditoCliente
{
    public function validar(Cliente $cliente, ?string $condicion, int $monedaId, float $importe, string $campo = 'estado'): void
    {
        if ($condicion !== 'CREDITO') {
            return;
        }
        if ($cliente->bloqueado && ! Configuracion::valor('ventas.permitir_credito_bloqueado', false)) {
            throw ValidationException::withMessages([$campo => 'El cliente está bloqueado para ventas a crédito.']);
        }
        $limite = (float) $cliente->limite_credito;
        if ($limite > 0 && Moneda::query()->whereKey($monedaId)->value('codigo') === 'PEN') {
            $deuda = $cliente->deudaPendiente('PEN');
            if ($deuda + $importe > $limite + 0.005) {
                throw ValidationException::withMessages([$campo => 'Se supera el crédito disponible del cliente: límite S/ '.number_format($limite, 2).', deuda S/ '.number_format($deuda, 2).'.']);
            }
        }
    }
}
