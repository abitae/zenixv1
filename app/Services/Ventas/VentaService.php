<?php

namespace App\Services\Ventas;

use App\Contracts\EmisorElectronico;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\TipoCambio;
use App\Models\Inventario\Lote;
use App\Models\Productos\ListaPrecio;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\CobroAplicacion;
use App\Models\User;
use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\PedidoVentaDetalle;
use App\Models\Ventas\Venta;
use App\Models\Ventas\VentaDetalle;
use App\Services\Inventario\MovimientoInventario;
use App\Services\Numerador;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Comprobantes de venta (FACTURA, BOLETA, NOTA_VENTA) y notas de crédito.
 * Emitir descuenta stock por lote (FEFO; desde un pedido, primero lo reservado), congela el costo promedio
 * en cada línea y deja el saldo por cobrar. Anular devuelve el stock al mismo costo y restituye la reserva del pedido.
 * La nota de crédito reduce el saldo del comprobante y, si es devolución, reingresa el stock al costo de venta.
 */
class VentaService
{
    public const TIPOS = ['FACTURA' => 'Factura', 'BOLETA' => 'Boleta', 'NOTA_VENTA' => 'Nota de venta'];

    /** SUNAT catálogo 09. */
    public const MOTIVOS_NOTA = [
        '01' => 'Anulación de la operación',
        '02' => 'Anulación por error en el RUC',
        '03' => 'Corrección por error en la descripción',
        '04' => 'Descuento global',
        '05' => 'Descuento por ítem',
        '06' => 'Devolución total',
        '07' => 'Devolución por ítem',
        '09' => 'Disminución en el valor',
        '10' => 'Otros conceptos',
    ];

    /** Motivos que reingresan mercadería. */
    public const MOTIVOS_DEVOLUCION = ['01', '02', '06', '07'];

    /** Motivos que revierten el comprobante completo. */
    public const MOTIVOS_TOTALES = ['01', '02', '06'];

    public function __construct(
        private Numerador $numerador,
        private LineasVenta $lineas,
        private ReservaStock $reservas,
        private MovimientoInventario $movimientos,
        private PedidoVentaService $pedidos,
        private ComisionService $comisiones,
        private CreditoCliente $credito,
        private EmisorElectronico $emisor,
    ) {}

    /* ---------------------------------------------------------------- Emisión */

    public function emitir(array $datos, User $usuario): Venta
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $pedido = null;
            if (! empty($datos['pedido_id'])) {
                $pedido = PedidoVenta::query()->lockForUpdate()->findOrFail($datos['pedido_id']);
                if ($pedido->tipo !== PedidoVenta::PEDIDO || ! in_array($pedido->estado, PedidoVentaService::FACTURABLES, true)) {
                    throw ValidationException::withMessages(['pedido_id' => 'Solo se facturan pedidos aprobados con saldo pendiente.']);
                }
                $datos = [
                    ...$datos,
                    ...$pedido->only(['cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'lista_precio_id', 'moneda_id', 'condicion_pago', 'dias_credito']),
                    'tipo_cambio' => (float) $pedido->tipo_cambio,
                ];
            }

            $tipo = $datos['tipo_comprobante'];
            $cliente = Cliente::query()->find($datos['cliente_id']);
            if (! $cliente || ! $cliente->activo) {
                throw ValidationException::withMessages(['cliente_id' => 'El cliente no existe o está inactivo.']);
            }
            if ($tipo === 'FACTURA' && $cliente->tipo_documento !== 'RUC') {
                throw ValidationException::withMessages(['tipo_comprobante' => 'La factura requiere un cliente con RUC; emita una boleta.']);
            }

            $fecha = $this->fechaEmision($datos['fecha_emision'] ?? null);
            $monedaId = (int) $datos['moneda_id'];
            $tipoCambio = (float) ($datos['tipo_cambio'] ?? 0) ?: TipoCambio::para($monedaId, $fecha->toDateString());
            $almacenId = (int) $datos['almacen_id'];
            $condicion = $datos['condicion_pago'] ?? 'CONTADO';
            $dias = $condicion === 'CREDITO' ? (int) ($datos['dias_credito'] ?? $cliente->dias_credito) : 0;

            $lineas = $pedido
                ? $this->lineasDePedido($pedido, $datos['items'])
                : $this->lineas->preparar($datos['items'], $this->listaPrecio($datos, $cliente), $monedaId, $tipoCambio, $fecha->toDateString());
            if (! $pedido) {
                $this->credito->validar($cliente, $condicion, $monedaId, LineasVenta::totales($lineas)['total'], 'condicion_pago');
            }

            [$serie, $referencia] = $this->numerador->siguiente($tipo, $almacenId);
            $venta = Venta::create([
                'serie_id' => $serie->id,
                'tipo_comprobante' => $tipo,
                'serie' => $serie->serie,
                'numero' => (int) $serie->correlativo,
                'pedido_id' => $pedido?->id,
                'cliente_id' => $cliente->id,
                'cliente_direccion_id' => $datos['cliente_direccion_id'] ?? null,
                'vendedor_id' => array_key_exists('vendedor_id', $datos) ? ($datos['vendedor_id'] ?: null) : ($cliente->vendedor_id ?? Vendedor::query()->where('user_id', $usuario->id)->value('id')),
                'almacen_id' => $almacenId,
                'fecha_emision' => $fecha,
                'fecha_vencimiento' => $fecha->copy()->addDays($dias)->toDateString(),
                'condicion_pago' => $condicion,
                'moneda_id' => $monedaId,
                'tipo_cambio' => $tipoCambio,
                'estado' => 'EMITIDA',
                'estado_pago' => 'PENDIENTE',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $creadas = collect();
            foreach ($lineas as $i => $linea) {
                $creadas = $creadas->merge($this->registrarLinea($venta, $linea, $referencia, $almacenId, $tipoCambio, $usuario, $i));
            }
            $this->cerrarTotales($venta, $creadas);

            if ($pedido) {
                foreach ($lineas as $linea) {
                    PedidoVentaDetalle::query()->whereKey($linea['pedido_detalle_id'])->increment('cantidad_atendida', $linea['cantidad']);
                }
                $this->pedidos->actualizarAtencion($pedido);
            }

            $this->comisiones->alEmitir($venta);
            $this->emisor->emitir($venta);

            return $venta->refresh();
        });
    }

    /** Líneas a facturar de un pedido: precio y descuento pactados, sin superar lo pendiente. */
    private function lineasDePedido(PedidoVenta $pedido, array $items): array
    {
        $detalles = $pedido->detalles()->get()->keyBy('id');
        $igv = LineasVenta::igvPorcentaje();
        $errores = [];
        $lineas = [];
        foreach (array_values($items) as $i => $item) {
            $detalle = $detalles[(int) ($item['pedido_detalle_id'] ?? 0)] ?? null;
            if (! $detalle) {
                $errores["items.$i.pedido_detalle_id"] = 'La línea no pertenece al pedido.';

                continue;
            }
            $cantidad = round((float) $item['cantidad'], 3);
            if ($cantidad <= 0) {
                continue;
            }
            if ($cantidad > $detalle->pendiente() + 0.0005) {
                $errores["items.$i.cantidad"] = 'La cantidad supera lo pendiente del pedido ('.(float) $detalle->pendiente().').';

                continue;
            }
            $descuento = (float) $detalle->cantidad > 0 ? round((float) $detalle->descuento * $cantidad / (float) $detalle->cantidad, 2) : 0.0;
            $lineas[] = [
                'pedido_detalle_id' => $detalle->id,
                'producto_id' => $detalle->producto_id,
                'producto_presentacion_id' => $detalle->producto_presentacion_id,
                'cantidad' => $cantidad,
                'factor' => (float) $detalle->factor,
                'precio_unitario' => (float) $detalle->precio_unitario,
                'descuento' => $descuento,
                'tipo_afectacion_igv' => $detalle->tipo_afectacion_igv,
                ...LineasVenta::importes($cantidad, (float) $detalle->precio_unitario, $descuento, $detalle->tipo_afectacion_igv, $igv),
            ];
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        if (! $lineas) {
            throw ValidationException::withMessages(['items' => 'Indique al menos una cantidad a facturar.']);
        }

        return $lineas;
    }

    /**
     * Descuenta el stock de una línea por lote y crea una línea del comprobante por cada lote usado,
     * con el costo promedio de salida congelado.
     *
     * @return Collection<int, VentaDetalle>
     */
    private function registrarLinea(Venta $venta, array $linea, string $referencia, int $almacenId, float $tipoCambio, User $usuario, int $i): Collection
    {
        $unidades = round($linea['cantidad'] * $linea['factor'], 3);
        $asignacion = isset($linea['pedido_detalle_id'])
            ? $this->desdeReserva(PedidoVentaDetalle::query()->findOrFail($linea['pedido_detalle_id']), $unidades, $almacenId, "items.$i.cantidad")
            : $this->desdeLibre($almacenId, (int) $linea['producto_id'], $unidades, "items.$i.cantidad");

        $bajoCosto = (bool) (Empresa::actual()?->permitir_vender_bajo_costo ?? false);
        $igv = LineasVenta::igvPorcentaje();
        $creadas = collect();
        $restoCantidad = $linea['cantidad'];
        $restoDescuento = $linea['descuento'];
        foreach ($asignacion as $k => [$lote, $u]) {
            $ultimo = $k === array_key_last($asignacion);
            $cantidad = $ultimo ? round($restoCantidad, 3) : round($u / $linea['factor'], 3);
            $descuento = $ultimo ? round($restoDescuento, 2) : round($linea['descuento'] * $u / $unidades, 2);
            $restoCantidad -= $cantidad;
            $restoDescuento -= $descuento;

            $kardex = $this->movimientos->salida($almacenId, $lote, 'VENTA', $venta, $referencia, $u, null, $usuario->id);
            $costo = (float) $kardex->costo_unitario;
            $importes = LineasVenta::importes($cantidad, $linea['precio_unitario'], $descuento, $linea['tipo_afectacion_igv'], $igv);

            if (! $bajoCosto && $u > 0 && $costo > $importes['subtotal'] * $tipoCambio / $u + 0.000001) {
                throw ValidationException::withMessages(["items.$i.precio_unitario" => 'El valor de venta sin IGV ('.number_format($importes['subtotal'] * $tipoCambio / $u, 4).' por unidad) es menor que el costo ('.number_format($costo, 4).'). La empresa no permite vender bajo costo.']);
            }

            $creadas->push(VentaDetalle::create([
                'venta_id' => $venta->id,
                'pedido_detalle_id' => $linea['pedido_detalle_id'] ?? null,
                'producto_id' => $linea['producto_id'],
                'producto_presentacion_id' => $linea['producto_presentacion_id'],
                'lote_id' => $lote->id,
                'cantidad' => $cantidad,
                'factor' => $linea['factor'],
                'cantidad_unidades' => $u,
                'precio_unitario' => $linea['precio_unitario'],
                'descuento' => $descuento,
                'tipo_afectacion_igv' => $linea['tipo_afectacion_igv'],
                'costo_unitario' => round($costo, 6),
                ...$importes,
            ]));
        }

        return $creadas;
    }

    /**
     * Consume la reserva de la línea del pedido por FEFO; lo que no esté reservado se toma del stock libre.
     *
     * @return list<array{0: Lote, 1: float}>
     */
    private function desdeReserva(PedidoVentaDetalle $detalle, float $unidades, int $almacenId, string $campo): array
    {
        $asignacion = [];
        $falta = $unidades;
        $reservas = $detalle->reservas()->with('lote')->get()
            ->sortBy(fn ($r) => $r->lote->fecha_vencimiento->format('Ymd').str_pad((string) $r->lote_id, 10, '0', STR_PAD_LEFT));
        foreach ($reservas as $reserva) {
            if ($falta <= 0.0005) {
                break;
            }
            $toma = round(min((float) $reserva->cantidad_unidades, $falta), 3);
            $this->reservas->descontar($reserva, $toma);
            $asignacion[] = [$reserva->lote, $toma];
            $falta = round($falta - $toma, 3);
        }
        if ($falta > 0.0005) {
            $asignacion = [...$asignacion, ...$this->desdeLibre($almacenId, (int) $detalle->producto_id, $falta, $campo)];
        }

        return $asignacion;
    }

    /** @return list<array{0: Lote, 1: float}> */
    private function desdeLibre(int $almacenId, int $productoId, float $unidades, string $campo): array
    {
        $lotes = $this->reservas->lotesVendibles($almacenId, $productoId);
        $libre = round($lotes->sum(fn ($s) => max(0, (float) $s->cantidad - (float) $s->cantidad_reservada)), 3);
        if ($libre + 0.0005 < $unidades) {
            throw ValidationException::withMessages([$campo => 'Stock disponible insuficiente: hay '.(float) $libre.' unidades libres y se necesitan '.(float) $unidades.'.']);
        }
        $asignacion = [];
        $falta = $unidades;
        foreach ($lotes as $stock) {
            if ($falta <= 0.0005) {
                break;
            }
            $toma = round(min(max(0, (float) $stock->cantidad - (float) $stock->cantidad_reservada), $falta), 3);
            if ($toma > 0) {
                $asignacion[] = [$stock->lote, $toma];
                $falta = round($falta - $toma, 3);
            }
        }

        return $asignacion;
    }

    private function cerrarTotales(Venta $venta, Collection $detalles): void
    {
        $totales = LineasVenta::totales($detalles->map(fn (VentaDetalle $d) => $d->only(['tipo_afectacion_igv', 'subtotal', 'descuento', 'igv', 'total'])));
        $venta->update([
            'op_gravada' => $totales['op_gravada'],
            'op_exonerada' => $totales['op_exonerada'],
            'op_inafecta' => $totales['op_inafecta'],
            'descuento' => $totales['descuento'],
            'igv' => $totales['igv'],
            'total' => $totales['total'],
            'saldo' => $totales['total'],
            'costo_total' => round($detalles->sum(fn (VentaDetalle $d) => (float) $d->costo_unitario * (float) $d->cantidad_unidades), 2),
        ]);
    }

    /* ---------------------------------------------------------------- Anulación */

    public function anular(Venta $venta, User $usuario, string $motivo): void
    {
        DB::transaction(function () use ($venta, $usuario, $motivo) {
            $venta = Venta::query()->lockForUpdate()->findOrFail($venta->id);
            if ($venta->tipo_comprobante === 'NOTA_CREDITO') {
                $this->anularNota($venta, $usuario, $motivo);

                return;
            }
            if ($venta->estado !== 'EMITIDA') {
                throw ValidationException::withMessages(['estado' => 'El comprobante ya está anulado.']);
            }
            if ($this->cobrosVigentes($venta)) {
                throw ValidationException::withMessages(['estado' => 'El comprobante tiene cobros registrados; anúlelos primero.']);
            }
            if ($venta->notasCredito()->where('estado', 'EMITIDA')->exists()) {
                throw ValidationException::withMessages(['estado' => 'El comprobante tiene notas de crédito vigentes; anúlelas primero.']);
            }

            $referencia = $venta->numero_completo;
            $pedido = $venta->pedido_id ? PedidoVenta::query()->lockForUpdate()->find($venta->pedido_id) : null;
            foreach ($venta->detalles()->with('lote')->orderBy('id')->get() as $d) {
                $this->movimientos->entrada((int) $venta->almacen_id, $d->lote, 'ANULACION', $venta, $referencia, (float) $d->cantidad_unidades, (float) $d->costo_unitario, $usuario->id, 'Anulación de venta');
                if ($pedido && $d->pedido_detalle_id && $pedido->estado !== PedidoVentaService::ANULADO) {
                    $linea = PedidoVentaDetalle::query()->lockForUpdate()->find($d->pedido_detalle_id);
                    if ($linea) {
                        $linea->update(['cantidad_atendida' => max(0, round((float) $linea->cantidad_atendida - (float) $d->cantidad, 3))]);
                        $this->reservas->restituir($linea, (int) $venta->almacen_id, (int) $d->lote_id, (float) $d->cantidad_unidades);
                    }
                }
            }
            if ($pedido && $pedido->estado !== PedidoVentaService::ANULADO) {
                $this->pedidos->actualizarAtencion($pedido);
            }

            $this->comisiones->anularDeVenta($venta);
            $this->emisor->anular($venta);
            $venta->update([
                'estado' => 'ANULADA',
                'saldo' => 0,
                'observacion' => mb_substr(trim(($venta->observacion ? $venta->observacion.' · ' : '').'Anulado: '.$motivo), 0, 255),
            ]);
        });
    }

    private function cobrosVigentes(Venta $venta): bool
    {
        return CobroAplicacion::query()->where('venta_id', $venta->id)
            ->whereHas('cobro', fn ($q) => $q->where('estado', '!=', 'ANULADO'))->exists();
    }

    /* ---------------------------------------------------------------- Notas de crédito */

    /**
     * @param  array{venta_referencia_id: int, motivo_nota: string, fecha_emision?: ?string, observacion?: ?string, items?: list<array{venta_detalle_id: int, cantidad?: float|string|null, monto?: float|string|null}>}  $datos
     */
    public function notaCredito(array $datos, User $usuario): Venta
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $origen = Venta::query()->lockForUpdate()->findOrFail($datos['venta_referencia_id']);
            if ($origen->estado !== 'EMITIDA' || $origen->tipo_comprobante === 'NOTA_CREDITO') {
                throw ValidationException::withMessages(['venta_referencia_id' => 'Solo se emiten notas de crédito sobre comprobantes vigentes.']);
            }
            $motivo = $datos['motivo_nota'];
            $devolucion = in_array($motivo, self::MOTIVOS_DEVOLUCION, true);
            $detalles = $origen->detalles()->with(['lote', 'notas' => fn ($q) => $q->whereHas('venta', fn ($v) => $v->where('estado', 'EMITIDA'))])->orderBy('id')->get()->keyBy('id');

            $items = in_array($motivo, self::MOTIVOS_TOTALES, true)
                ? $detalles->map(fn (VentaDetalle $d) => ['venta_detalle_id' => $d->id, 'cantidad' => (float) $d->cantidad - (float) $d->notas->sum('cantidad')])->values()->all()
                : ($datos['items'] ?? []);

            $igv = LineasVenta::igvPorcentaje();
            $errores = [];
            $lineas = [];
            foreach (array_values($items) as $i => $item) {
                $d = $detalles[(int) $item['venta_detalle_id']] ?? null;
                if (! $d) {
                    $errores["items.$i.venta_detalle_id"] = 'La línea no pertenece al comprobante.';

                    continue;
                }
                $montoPrevio = (float) $d->notas->sum('total');
                if ($devolucion) {
                    $cantidad = round((float) ($item['cantidad'] ?? 0), 3);
                    $pendiente = round((float) $d->cantidad - (float) $d->notas->sum('cantidad'), 3);
                    if ($cantidad <= 0) {
                        continue;
                    }
                    if ($cantidad > $pendiente + 0.0005) {
                        $errores["items.$i.cantidad"] = 'Supera lo vendido y no devuelto ('.(float) $pendiente.').';

                        continue;
                    }
                    $descuento = (float) $d->cantidad > 0 ? round((float) $d->descuento * $cantidad / (float) $d->cantidad, 2) : 0.0;
                    $importes = LineasVenta::importes($cantidad, (float) $d->precio_unitario, $descuento, $d->tipo_afectacion_igv, $igv);
                    $lineas[] = [$d, $cantidad, round($cantidad * (float) $d->factor, 3), (float) $d->precio_unitario, $descuento, $importes];
                } else {
                    $monto = round((float) ($item['monto'] ?? 0), 2);
                    if ($monto <= 0) {
                        continue;
                    }
                    if ($monto > round((float) $d->total - $montoPrevio, 2) + 0.005) {
                        $errores["items.$i.monto"] = 'Supera el importe pendiente de la línea ('.number_format((float) $d->total - $montoPrevio, 2).').';

                        continue;
                    }
                    $lineas[] = [$d, 0.0, 0.0, $monto, 0.0, LineasVenta::importes(1, $monto, 0, $d->tipo_afectacion_igv, $igv)];
                }
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            if (! $lineas) {
                throw ValidationException::withMessages(['items' => $devolucion ? 'Indique al menos una cantidad a devolver.' : 'Indique al menos un importe.']);
            }

            $total = round(array_sum(array_map(fn ($l) => $l[5]['total'], $lineas)), 2);
            $acreditado = (float) $origen->notasCredito()->where('estado', 'EMITIDA')->sum('total');
            if ($total > round((float) $origen->total - $acreditado, 2) + 0.005) {
                throw ValidationException::withMessages(['items' => 'La nota supera el importe aún no acreditado del comprobante ('.number_format((float) $origen->total - $acreditado, 2).').']);
            }

            $fecha = $this->fechaEmision($datos['fecha_emision'] ?? null);
            [$serie, $referencia] = $this->numerador->siguiente('NOTA_CREDITO', (int) $origen->almacen_id);
            $nota = Venta::create([
                ...$origen->only(['cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'condicion_pago', 'moneda_id', 'tipo_cambio']),
                'serie_id' => $serie->id,
                'tipo_comprobante' => 'NOTA_CREDITO',
                'serie' => $serie->serie,
                'numero' => (int) $serie->correlativo,
                'venta_referencia_id' => $origen->id,
                'motivo_nota' => $motivo,
                'fecha_emision' => $fecha,
                'fecha_vencimiento' => $fecha->toDateString(),
                'estado' => 'EMITIDA',
                'estado_pago' => 'PAGADO',
                'user_id' => $usuario->id,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $creadas = collect();
            foreach ($lineas as [$d, $cantidad, $unidades, $precio, $descuento, $importes]) {
                if ($unidades > 0) {
                    $this->movimientos->entrada((int) $origen->almacen_id, $d->lote, 'DEVOLUCION_CLIENTE', $nota, $referencia, $unidades, (float) $d->costo_unitario, $usuario->id, 'Devolución de '.$origen->numero_completo);
                }
                $creadas->push(VentaDetalle::create([
                    'venta_id' => $nota->id,
                    'venta_detalle_referencia_id' => $d->id,
                    'producto_id' => $d->producto_id,
                    'producto_presentacion_id' => $d->producto_presentacion_id,
                    'lote_id' => $d->lote_id,
                    'cantidad' => $cantidad,
                    'factor' => $d->factor,
                    'cantidad_unidades' => $unidades,
                    'precio_unitario' => $precio,
                    'descuento' => $descuento,
                    'tipo_afectacion_igv' => $d->tipo_afectacion_igv,
                    'costo_unitario' => $unidades > 0 ? $d->costo_unitario : 0,
                    ...$importes,
                ]));
            }
            $this->cerrarTotales($nota, $creadas);
            $nota->refresh();

            // Se aplica al saldo por cobrar; el exceso queda como saldo a favor del cliente en la nota
            $aplicado = min((float) $origen->saldo, (float) $nota->total);
            $this->ajustarSaldo($origen, round((float) $origen->saldo - $aplicado, 2));
            $nota->update(['saldo' => round((float) $nota->total - $aplicado, 2), 'estado_pago' => (float) $nota->total - $aplicado > 0.004 ? 'PENDIENTE' : 'PAGADO']);

            $this->comisiones->alEmitir($nota);
            $this->emisor->emitir($nota);

            return $nota->refresh();
        });
    }

    /** Anula la nota: retira lo devuelto al costo con que ingresó y repone el saldo del comprobante. */
    private function anularNota(Venta $nota, User $usuario, string $motivo): void
    {
        if ($nota->estado !== 'EMITIDA') {
            throw ValidationException::withMessages(['estado' => 'La nota de crédito ya está anulada.']);
        }
        $origen = Venta::query()->lockForUpdate()->findOrFail($nota->venta_referencia_id);
        $referencia = $nota->numero_completo;
        foreach ($nota->detalles()->with('lote')->where('cantidad_unidades', '>', 0)->orderBy('id')->get() as $d) {
            $this->movimientos->salida((int) $nota->almacen_id, $d->lote, 'ANULACION', $nota, $referencia, (float) $d->cantidad_unidades, (float) $d->costo_unitario, $usuario->id, 'Anulación de nota de crédito');
        }
        if ($origen->estado === 'EMITIDA') {
            $aplicado = round((float) $nota->total - (float) $nota->saldo, 2);
            $this->ajustarSaldo($origen, min((float) $origen->total, round((float) $origen->saldo + $aplicado, 2)));
        }
        $this->comisiones->anularDeVenta($nota);
        $this->emisor->anular($nota);
        $nota->update([
            'estado' => 'ANULADA',
            'saldo' => 0,
            'observacion' => mb_substr(trim(($nota->observacion ? $nota->observacion.' · ' : '').'Anulado: '.$motivo), 0, 255),
        ]);
    }

    /* ---------------------------------------------------------------- Apoyo */

    public static function estadoPago(float $saldo, float $total, bool $conCobros): string
    {
        return $saldo <= 0.004 ? 'PAGADO' : ($conCobros && $saldo < $total ? 'PARCIAL' : 'PENDIENTE');
    }

    private function ajustarSaldo(Venta $venta, float $saldo): void
    {
        $conCobros = $this->cobrosVigentes($venta);
        $venta->update(['saldo' => max(0, $saldo), 'estado_pago' => self::estadoPago($saldo, (float) $venta->total, $conCobros)]);
    }

    private function listaPrecio(array $datos, Cliente $cliente): ?int
    {
        if (array_key_exists('lista_precio_id', $datos)) {
            return $datos['lista_precio_id'] ?: null;
        }

        return $cliente->lista_precio_id ?? ListaPrecio::query()->where('es_defecto', true)->where('activo', true)->value('id');
    }

    /** Fecha de emisión: con solo la fecha, toma la hora actual para ordenar el kardex. */
    private function fechaEmision(?string $valor): Carbon
    {
        if (! $valor) {
            return Carbon::now();
        }
        $fecha = Carbon::parse($valor);

        return strlen($valor) <= 10 ? $fecha->setTimeFrom(Carbon::now()) : $fecha;
    }
}
