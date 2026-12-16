<?php

namespace App\Services\Ventas;

use App\Models\Configuracion\Configuracion;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\TipoCambio;
use App\Models\Productos\ListaPrecio;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use App\Models\User;
use App\Models\Ventas\PedidoVenta;
use App\Services\Numerador;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de cotizaciones y pedidos (misma tabla): cabecera con valores por defecto del cliente,
 * líneas calculadas por LineasVenta y control de versión contra ediciones simultáneas.
 *
 * @property Numerador $numerador
 * @property LineasVenta $lineas
 */
trait GuardaDocumentoVenta
{
    /** Huella del documento y sus líneas: el formulario la devuelve para detectar cambios de otro usuario. */
    public static function version(PedidoVenta $documento): string
    {
        $documento->loadMissing(['detalles' => fn ($q) => $q->orderBy('id')]);

        return hash('sha256', json_encode([
            $documento->getAttributes(),
            $documento->detalles->sortBy('id')->map(fn ($d) => $d->getAttributes())->values()->all(),
        ], JSON_THROW_ON_ERROR));
    }

    protected function comprobarVersion(PedidoVenta $documento, array $datos): void
    {
        if (! empty($datos['version']) && self::version($documento) !== $datos['version']) {
            throw ValidationException::withMessages(['version' => 'Otro usuario modificó este documento. Cierre y vuelva a abrir para revisar los cambios.']);
        }
    }

    /**
     * Crea o actualiza el documento con sus líneas. Debe llamarse dentro de una transacción.
     */
    protected function guardarDocumento(?PedidoVenta $documento, string $tipo, string $tipoSerie, array $datos, User $usuario, string $estadoInicial): PedidoVenta
    {
        $cliente = Cliente::query()->find($datos['cliente_id']);
        if (! $cliente || ! $cliente->activo) {
            throw ValidationException::withMessages(['cliente_id' => 'El cliente no existe o está inactivo.']);
        }
        if (! empty($datos['cliente_direccion_id']) && ! $cliente->direcciones()->whereKey($datos['cliente_direccion_id'])->exists()) {
            throw ValidationException::withMessages(['cliente_direccion_id' => 'La dirección no pertenece al cliente.']);
        }

        $fecha = Carbon::parse($datos['fecha'] ?? now());
        $listaId = array_key_exists('lista_precio_id', $datos)
            ? ($datos['lista_precio_id'] ?: null)
            : ($cliente->lista_precio_id ?? ListaPrecio::query()->where('es_defecto', true)->where('activo', true)->value('id'));
        $monedaId = (int) ($datos['moneda_id'] ?? null
            ?: ($listaId ? ListaPrecio::query()->whereKey($listaId)->value('moneda_id') : null)
            ?: Moneda::base()?->id);
        if (! $monedaId) {
            throw ValidationException::withMessages(['moneda_id' => 'Configure una moneda base antes de vender.']);
        }
        $tipoCambio = (float) ($datos['tipo_cambio'] ?? 0) ?: TipoCambio::para($monedaId, $fecha->toDateString());
        $vendedorId = array_key_exists('vendedor_id', $datos)
            ? ($datos['vendedor_id'] ?: null)
            : ($cliente->vendedor_id ?? Vendedor::query()->where('user_id', $usuario->id)->where('activo', true)->value('id'));
        $condicion = $datos['condicion_pago'] ?? $cliente->condicion_pago ?? 'CONTADO';
        $dias = $condicion === 'CREDITO' ? (int) ($datos['dias_credito'] ?? $cliente->dias_credito ?? 0) : 0;
        $validez = (int) Configuracion::valor('ventas.dias_validez_pedido', 7);

        $lineas = $this->lineas->preparar($datos['items'], $listaId, $monedaId, $tipoCambio, $fecha->toDateString());
        $totales = LineasVenta::totales($lineas);

        if (! $documento) {
            [$serie, $numero] = $this->numerador->siguiente($tipoSerie, (int) $datos['almacen_id']);
            $documento = new PedidoVenta([
                'serie_id' => $serie->id,
                'numero' => $numero,
                'tipo' => $tipo,
                'user_id' => $usuario->id,
                'origen_id' => $datos['origen_id'] ?? null,
            ]);
        }

        $documento->fill([
            'fecha' => $fecha,
            'cliente_id' => $cliente->id,
            'cliente_direccion_id' => $datos['cliente_direccion_id'] ?? null,
            'vendedor_id' => $vendedorId,
            'almacen_id' => (int) $datos['almacen_id'],
            'lista_precio_id' => $listaId,
            'moneda_id' => $monedaId,
            'tipo_cambio' => $tipoCambio,
            'condicion_pago' => $condicion,
            'dias_credito' => $dias,
            'valido_hasta' => $datos['valido_hasta'] ?? $fecha->copy()->addDays($validez)->toDateString(),
            'subtotal' => $totales['subtotal'],
            'descuento' => $totales['descuento'],
            'igv' => $totales['igv'],
            'total' => $totales['total'],
            'estado' => $estadoInicial,
            'observacion' => $datos['observacion'] ?? null,
        ])->save();

        $this->sincronizarLineas($documento, $lineas, $datos['items']);

        return $documento->refresh();
    }

    /** Actualiza las líneas existentes por id, agrega las nuevas y elimina las que ya no vienen. */
    private function sincronizarLineas(PedidoVenta $documento, array $lineas, array $items): void
    {
        $actuales = $documento->detalles()->get()->keyBy('id');
        $conservar = [];
        foreach ($lineas as $i => $linea) {
            $detalle = $linea['id'] && isset($actuales[$linea['id']]) ? $actuales[$linea['id']] : $documento->detalles()->make();
            $detalle->fill([
                ...collect($linea)->except('id')->all(),
                'origen_detalle_id' => $detalle->origen_detalle_id ?? ($items[$i]['origen_detalle_id'] ?? null),
            ])->save();
            $conservar[] = $detalle->id;
        }
        $documento->detalles()->whereKeyNot($conservar)->delete();
    }

    protected function exigirEstado(PedidoVenta $documento, array $estados, string $accion): void
    {
        if (! in_array($documento->estado, $estados, true)) {
            $nombre = $documento->tipo === PedidoVenta::COTIZACION ? 'la cotización' : 'el pedido';
            throw ValidationException::withMessages(['estado' => "No se puede {$accion} {$nombre} en estado ".mb_strtolower(str_replace('_', ' ', $documento->estado)).'.']);
        }
    }

    /** Relee el documento con bloqueo dentro de la transacción actual. */
    protected function bloquear(PedidoVenta $documento): PedidoVenta
    {
        return PedidoVenta::query()->lockForUpdate()->findOrFail($documento->id);
    }
}
