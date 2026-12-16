<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Simula día a día SEED_MESES meses de operación en las 4 sucursales, manteniendo el kardex consistente:
 *
 *  - Inventario inicial (ajuste INVENTARIO_INICIAL) por sucursal.
 *  - Compras (con su orden de compra) lunes y jueves, al almacén principal y a veces directo a una sucursal.
 *  - Transferencias semanales (lunes) del principal a las demás sucursales.
 *  - Ventas diarias (facturas y boletas) con asignación de lotes FEFO, pedidos facturados, anulaciones
 *    y notas de crédito por devolución.
 *  - Ajustes de fin de mes: baja de lotes vencidos y mermas.
 *  - Pedidos pendientes recientes con stock reservado.
 *
 * Convenciones de importes:
 *  - Precios de venta (listas de precio) INCLUYEN IGV. En venta_detalles: total = cantidad × precio − descuento,
 *    subtotal = total / 1.18 (gravado) e igv = total − subtotal.
 *  - Precios de compra NO incluyen IGV. proveedor_productos.ultimo_precio es por presentación de compra, en soles.
 *  - kardex.documento_type usa alias de morph map: ajuste_inventario, compra, venta, transferencia.
 */
class MovimientoSeeder extends Seeder
{
    use SeederHelpers;

    private const IGV = 0.18;

    // ---- Estado del inventario en memoria ----
    /** @var array<int, array<int, float>> [almacen][lote] => cantidad */
    private array $stock = [];

    /** @var array<int, array<int, float>> [almacen][lote] => reservada */
    private array $reservada = [];

    /** @var array<int, array<int, float>> [almacen][producto] => saldo */
    private array $saldo = [];

    /** @var array<int, array<int, float>> [almacen][producto] => saldo valorizado */
    private array $valor = [];

    /** @var array<int, array<int, array<int, true>>> [almacen][producto][lote] */
    private array $lotesAlmacen = [];

    /** @var array<int, array{producto_id:int, vence:string, libera:string, costo:float}> */
    private array $lotes = [];

    /** @var array<int, list<int>> [producto] => lotes */
    private array $lotesProducto = [];

    private array $kardex = [];

    private int $contadorLotes = 0;

    // ---- Datos maestros cargados ----
    private array $almacenes = [];

    private int $principal;

    private array $usuarios = [];

    private array $vendedores = [];

    private array $productos = [];

    private array $presentaciones = [];

    private array $proveedores = [];

    private array $ofertas = [];

    private array $preciosLista = [];

    private int $listaDefecto;

    private array $clientes = [];

    private object $clienteVarios;

    private array $tipoCambio = [];

    private int $usd;

    private int $pen;

    // ---- Auxiliares ----
    private Carbon $reloj;

    private Carbon $hoy;

    private array $ventasRecientes = [];

    private array $preciosActualizados = [];

    private array $seriesProveedor = [];

    public function run(): void
    {
        $this->hoy = Carbon::today();
        $inicio = $this->hoy->copy()->subMonths($this->meses());
        $this->cargarDatos();

        DB::transaction(function () use ($inicio) {
            $this->inventarioInicial($inicio);

            for ($dia = $inicio->copy()->addDay(); $dia->lte($this->hoy); $dia->addDay()) {
                $this->reloj = $dia->copy()->setTime(8, 0);

                if (! $dia->isSunday()) {
                    if ($dia->isMonday() || $dia->isThursday()) {
                        $this->comprasDelDia($dia);
                    }
                    if ($dia->isMonday()) {
                        $this->transferenciasDelDia($dia);
                    }
                    $this->ventasDelDia($dia);
                }

                if ($dia->isLastOfMonth() && $dia->lt($this->hoy)) {
                    $this->ajustesFinDeMes($dia);
                }
            }

            $this->pedidosPendientes();
            $this->persistir();
        });
    }

    // =====================================================================
    // Carga de datos
    // =====================================================================

    private function cargarDatos(): void
    {
        $this->almacenes = DB::table('almacenes')->orderBy('codigo')->get()->keyBy('id')->all();
        $this->principal = (int) collect($this->almacenes)->firstWhere('es_principal', true)->id;

        $usuarios = DB::table('users')->pluck('id', 'email')->all();
        $this->usuarios = ['gerente' => $usuarios['gerente@zenix.test'], 'compras' => $usuarios['compras@zenix.test']];
        $n = 1;
        foreach ($this->almacenes as $id => $almacen) {
            $this->usuarios['almacen'][$id] = $usuarios["almacen{$n}@zenix.test"];
            $this->usuarios['caja'][$id] = $usuarios["caja{$n}@zenix.test"];
            $n++;
        }

        foreach (DB::table('vendedores')->join('users', 'users.id', '=', 'vendedores.user_id')
            ->get(['vendedores.id', 'users.almacen_defecto_id as almacen_id']) as $v) {
            $this->vendedores[$v->almacen_id][] = (int) $v->id;
        }

        foreach (DB::table('productos')->get(['id', 'tipo_afectacion_igv', 'stock_minimo']) as $p) {
            $this->productos[$p->id] = ['igv' => $p->tipo_afectacion_igv, 'min' => (float) $p->stock_minimo, 'costo' => 0.0];
        }
        foreach (DB::table('producto_presentaciones')->orderBy('factor')->get(['id', 'producto_id', 'factor', 'precio_venta', 'es_compra']) as $pr) {
            $this->presentaciones[$pr->producto_id][] = ['id' => (int) $pr->id, 'factor' => (float) $pr->factor, 'precio' => (float) $pr->precio_venta, 'compra' => (bool) $pr->es_compra];
            if ((float) $pr->factor === 1.0) {
                $this->productos[$pr->producto_id]['costo'] = round($pr->precio_venta / (1 + self::IGV) * 0.70, 6);
            }
        }

        $this->pen = (int) DB::table('monedas')->where('codigo', 'PEN')->value('id');
        $this->usd = (int) DB::table('monedas')->where('codigo', 'USD')->value('id');
        $this->tipoCambio = DB::table('tipos_cambio')->pluck('venta', 'fecha')->map(fn ($v) => (float) $v)->all();

        $this->proveedores = DB::table('proveedores')->get(['id', 'moneda_id', 'dias_credito'])->keyBy('id')->all();
        foreach (DB::table('proveedor_productos')->get(['proveedor_id', 'producto_id', 'ultimo_precio', 'preferido']) as $o) {
            $this->ofertas[$o->producto_id][] = ['proveedor' => (int) $o->proveedor_id, 'precio' => (float) $o->ultimo_precio, 'preferido' => (bool) $o->preferido];
        }

        foreach (DB::table('lista_precio_detalles')->get(['lista_precio_id', 'producto_presentacion_id', 'precio']) as $lp) {
            $this->preciosLista[$lp->lista_precio_id][$lp->producto_presentacion_id] = (float) $lp->precio;
        }
        $this->listaDefecto = (int) DB::table('listas_precio')->where('es_defecto', true)->value('id');

        $direcciones = DB::table('cliente_direcciones')->where('principal', true)->pluck('id', 'cliente_id')->all();
        $clientes = DB::table('clientes')
            ->leftJoin('vendedores', 'vendedores.id', '=', 'clientes.vendedor_id')
            ->leftJoin('users', 'users.id', '=', 'vendedores.user_id')
            ->get(['clientes.*', 'users.almacen_defecto_id as almacen_id']);
        foreach ($clientes as $c) {
            $c->direccion_id = $direcciones[$c->id] ?? null;
            if ($c->numero_documento === TercerosSeeder::RUC_CLIENTES_VARIOS) {
                $this->clienteVarios = $c;
            } else {
                $this->clientes[$c->almacen_id][] = $c;
            }
        }
    }

    // =====================================================================
    // Motor de inventario
    // =====================================================================

    private function momento(): string
    {
        return $this->reloj->addMinutes(mt_rand(2, 9))->toDateTimeString();
    }

    private function costoPromedio(int $almacen, int $producto): float
    {
        $saldo = $this->saldo[$almacen][$producto] ?? 0;

        return $saldo > 0 ? $this->valor[$almacen][$producto] / $saldo : $this->productos[$producto]['costo'];
    }

    /** Registra un movimiento en el kardex y actualiza saldos. Devuelve el costo unitario aplicado. */
    private function mover(string $fecha, int $almacen, int $lote, string $tipo, ?string $docTipo, ?int $docId, ?string $ref,
        float $entrada, float $salida, ?float $costo, ?int $usuario): float
    {
        $producto = $this->lotes[$lote]['producto_id'];
        $saldo = $this->saldo[$almacen][$producto] ?? 0.0;
        $valor = $this->valor[$almacen][$producto] ?? 0.0;

        if ($entrada > 0) {
            $costo ??= $this->costoPromedio($almacen, $producto);
            $saldo += $entrada;
            $valor += $entrada * $costo;
        } else {
            $costo = $this->costoPromedio($almacen, $producto);
            $saldo -= $salida;
            $valor = $saldo > 0 ? max(0, $valor - $salida * $costo) : 0.0;
        }

        $this->saldo[$almacen][$producto] = $saldo;
        $this->valor[$almacen][$producto] = $valor;
        $this->stock[$almacen][$lote] = ($this->stock[$almacen][$lote] ?? 0) + $entrada - $salida;
        $this->lotesAlmacen[$almacen][$producto][$lote] = true;

        $cantidad = $entrada > 0 ? $entrada : $salida;
        $this->kardex[] = [
            'fecha' => $fecha,
            'almacen_id' => $almacen,
            'producto_id' => $producto,
            'lote_id' => $lote,
            'tipo_movimiento' => $tipo,
            'documento_type' => $docTipo,
            'documento_id' => $docId,
            'documento_ref' => $ref,
            'cantidad_entrada' => $entrada,
            'cantidad_salida' => $salida,
            'saldo_cantidad' => round($saldo, 3),
            'saldo_lote' => round($this->stock[$almacen][$lote], 3),
            'costo_unitario' => round($costo, 6),
            'costo_total' => round($cantidad * $costo, 2),
            'costo_promedio' => round($saldo > 0 ? $valor / $saldo : $costo, 6),
            'saldo_valorizado' => round($valor, 2),
            'user_id' => $usuario,
            'observacion' => null,
            'created_at' => $fecha,
            'updated_at' => $fecha,
        ];
        if (count($this->kardex) >= 1000) {
            $this->vaciarKardex();
        }

        return $costo;
    }

    private function vaciarKardex(): void
    {
        $this->insertarMasivo('kardex', $this->kardex);
        $this->kardex = [];
    }

    private function crearLote(int $producto, string $vence, string $fabricacion, ?int $proveedor, float $costo, string $libera): int
    {
        $this->contadorLotes++;
        $numero = strtoupper($this->faker()->lexify('??')).substr(str_replace('-', '', $fabricacion), 2, 4).sprintf('%04d', $this->contadorLotes);
        $id = DB::table('lotes')->insertGetId([
            'producto_id' => $producto,
            'numero_lote' => $numero,
            'fecha_fabricacion' => $fabricacion,
            'fecha_vencimiento' => $vence,
            'estado' => 'LIBERADO',
            'proveedor_id' => $proveedor,
        ] + $this->ts());

        $this->lotes[$id] = ['producto_id' => $producto, 'vence' => $vence, 'libera' => $libera, 'costo' => $costo, 'numero' => $numero];
        $this->lotesProducto[$producto][] = $id;

        return $id;
    }

    /** Lotes vendibles (liberados, no vencidos, con stock libre) ordenados FEFO. @return array<int, float> lote => disponible */
    private function lotesDisponibles(int $almacen, int $producto, string $fecha): array
    {
        $dia = substr($fecha, 0, 10);
        $disponibles = [];
        foreach (array_keys($this->lotesAlmacen[$almacen][$producto] ?? []) as $lote) {
            $libre = ($this->stock[$almacen][$lote] ?? 0) - ($this->reservada[$almacen][$lote] ?? 0);
            $info = $this->lotes[$lote];
            if ($libre > 0 && $info['vence'] > $dia && $info['libera'] <= $dia) {
                $disponibles[$lote] = $libre;
            }
        }
        uksort($disponibles, fn ($a, $b) => strcmp($this->lotes[$a]['vence'], $this->lotes[$b]['vence']));

        return $disponibles;
    }

    /** Asigna presentaciones completas por FEFO. @return list<array{0:int,1:float}> [lote, presentaciones] */
    private function asignarFefo(int $almacen, int $producto, float $factor, float $cantidad, string $fecha): array
    {
        $asignacion = [];
        foreach ($this->lotesDisponibles($almacen, $producto, $fecha) as $lote => $libre) {
            $tomar = min($cantidad, floor($libre / $factor));
            if ($tomar > 0) {
                $asignacion[] = [$lote, (float) $tomar];
                $cantidad -= $tomar;
            }
            if ($cantidad <= 0) {
                break;
            }
        }

        return $asignacion;
    }

    private function disponible(int $almacen, int $producto, string $fecha): float
    {
        return array_sum($this->lotesDisponibles($almacen, $producto, $fecha));
    }

    private function tipoCambio(string $fecha): float
    {
        return $this->tipoCambio[substr($fecha, 0, 10)] ?? 3.75;
    }

    // =====================================================================
    // Inventario inicial
    // =====================================================================

    private function inventarioInicial(Carbon $inicio): void
    {
        // Lotes iniciales por producto: uno de vencimiento cercano y otro lejano
        $lotesIniciales = [];
        foreach ($this->productos as $productoId => $p) {
            $costo = $p['costo'] * $this->aleatorio(0.95, 1.05);
            $fab = $inicio->copy()->subMonths(mt_rand(3, 12))->toDateString();
            $lotesIniciales[$productoId] = [
                $this->crearLote($productoId, $inicio->copy()->addMonths(mt_rand(2, 10))->toDateString(), $fab, null, $costo, $inicio->toDateString()),
                $this->crearLote($productoId, $inicio->copy()->addMonths(mt_rand(12, 30))->toDateString(), $fab, null, $costo, $inicio->toDateString()),
            ];
        }

        foreach ($this->almacenes as $almacenId => $almacen) {
            $esPrincipal = $almacenId === $this->principal;
            $this->reloj = $inicio->copy()->setTime(7, 0);
            $fecha = $this->momento();
            $serie = $this->serie('AJUSTE', $almacenId);
            [, $ref] = $this->numerar($serie);

            $ajusteId = DB::table('ajustes_inventario')->insertGetId([
                'serie_id' => $serie->id,
                'numero' => $ref,
                'fecha' => $fecha,
                'almacen_id' => $almacenId,
                'motivo' => 'INVENTARIO_INICIAL',
                'estado' => 'APROBADO',
                'user_id' => $this->usuarios['almacen'][$almacenId],
                'aprobado_por' => $this->usuarios['gerente'],
                'observacion' => 'Carga inicial de inventario (datos de prueba)',
            ] + $this->ts($fecha));

            $detalles = [];
            foreach ($this->productos as $productoId => $p) {
                if (! $esPrincipal && ! $this->chance(0.75)) {
                    continue;
                }
                $total = round($p['min'] * ($esPrincipal ? 8 : 2.5) * $this->aleatorio(0.7, 1.3));
                $lotes = $esPrincipal || $this->chance(0.5) ? $lotesIniciales[$productoId] : [$this->elegir($lotesIniciales[$productoId])];
                $porLote = max(1, floor($total / count($lotes)));

                foreach ($lotes as $lote) {
                    $costo = $this->mover($fecha, $almacenId, $lote, 'INVENTARIO_INICIAL', 'ajuste_inventario', $ajusteId, $ref, $porLote, 0, $this->lotes[$lote]['costo'], $this->usuarios['almacen'][$almacenId]);
                    $detalles[] = [
                        'ajuste_id' => $ajusteId, 'producto_id' => $productoId, 'lote_id' => $lote,
                        'cantidad_sistema' => 0, 'cantidad_fisica' => $porLote, 'diferencia' => $porLote, 'costo_unitario' => round($costo, 6),
                    ] + $this->ts($fecha);
                }
            }
            $this->insertarMasivo('ajuste_detalles', $detalles);
        }
    }

    // =====================================================================
    // Compras
    // =====================================================================

    private function comprasDelDia(Carbon $dia): void
    {
        foreach ($this->almacenes as $almacenId => $almacen) {
            $esPrincipal = $almacenId === $this->principal;
            if (! $esPrincipal && ! $this->chance(0.25)) {
                continue;
            }
            [$umbral, $objetivo] = $esPrincipal ? [5, 16] : [1, 3];

            $porProveedor = [];
            foreach ($this->productos as $productoId => $p) {
                $saldo = $this->saldo[$almacenId][$productoId] ?? 0;
                if ($saldo >= $p['min'] * $umbral || empty($this->ofertas[$productoId])) {
                    continue;
                }
                $ofertas = $this->ofertas[$productoId];
                $oferta = $this->chance(0.85) ? (collect($ofertas)->firstWhere('preferido', true) ?? $ofertas[0]) : $this->elegir($ofertas);
                $porProveedor[$oferta['proveedor']][] = [$productoId, $p['min'] * $objetivo - $saldo];
            }

            foreach ($porProveedor as $proveedorId => $items) {
                foreach (array_chunk($items, 15) as $grupo) {
                    $this->crearCompra($dia, $almacenId, $proveedorId, $grupo);
                }
            }
        }
    }

    private function crearCompra(Carbon $dia, int $almacenId, int $proveedorId, array $items): void
    {
        $proveedor = $this->proveedores[$proveedorId];
        $fecha = $this->momento();
        $enDolares = (int) $proveedor->moneda_id === $this->usd;
        $tc = $enDolares ? $this->tipoCambio($fecha) : 1.0;
        $fechaOc = $dia->copy()->subDays(mt_rand(1, 4))->setTime(10, 0)->toDateTimeString();

        // Líneas
        $lineas = [];
        foreach ($items as [$productoId, $unidades]) {
            $pres = collect($this->presentaciones[$productoId])->firstWhere('compra', true);
            $cajas = max(1, ceil($unidades / $pres['factor']));
            $precioSoles = ($this->preciosActualizados[$proveedorId][$productoId]
                ?? collect($this->ofertas[$productoId])->firstWhere('proveedor', $proveedorId)['precio']) * $this->aleatorio(0.985, 1.025);
            $precio = round($precioSoles / $tc, 6);
            $descuento = $this->chance(0.1) ? round($cajas * $precio * 0.03, 2) : 0.0;
            $lineas[] = [
                'producto' => $productoId,
                'pres' => $pres,
                'cajas' => $cajas,
                'bonif' => $this->chance(0.15) ? floor($cajas / 10) : 0,
                'precio' => $precio,
                'precio_soles' => $precioSoles,
                'descuento' => $descuento,
                'subtotal' => round($cajas * $precio - $descuento, 2),
            ];
        }
        $subtotal = round(array_sum(array_column($lineas, 'subtotal')), 2);
        $igv = round($subtotal * self::IGV, 2);
        $moneda = $enDolares ? $this->usd : $this->pen;

        // Orden de compra (ya recibida)
        $serieOc = $this->serie('ORDEN_COMPRA');
        [, $refOc] = $this->numerar($serieOc);
        $ocId = DB::table('ordenes_compra')->insertGetId([
            'serie_id' => $serieOc->id,
            'numero' => $refOc,
            'fecha' => substr($fechaOc, 0, 10),
            'proveedor_id' => $proveedorId,
            'almacen_id' => $almacenId,
            'moneda_id' => $moneda,
            'tipo_cambio' => $tc,
            'condicion_pago' => $proveedor->dias_credito ? "CREDITO_{$proveedor->dias_credito}" : 'CONTADO',
            'fecha_entrega' => $dia->toDateString(),
            'subtotal' => $subtotal,
            'igv' => $igv,
            'total' => $subtotal + $igv,
            'estado' => 'RECIBIDA',
            'user_id' => $this->usuarios['compras'],
            'aprobado_por' => $this->usuarios['gerente'],
        ] + $this->ts($fechaOc));

        foreach ($lineas as &$l) {
            $l['oc_detalle'] = DB::table('orden_compra_detalles')->insertGetId([
                'orden_compra_id' => $ocId,
                'producto_id' => $l['producto'],
                'producto_presentacion_id' => $l['pres']['id'],
                'cantidad' => $l['cajas'],
                'cantidad_recibida' => $l['cajas'],
                'precio_unitario' => $l['precio'],
                'descuento' => $l['descuento'],
                'subtotal' => $l['subtotal'],
            ] + $this->ts($fechaOc));
        }
        unset($l);

        // Comprobante del proveedor
        $this->seriesProveedor[$proveedorId] ??= ['F'.sprintf('%03d', mt_rand(1, 30)), mt_rand(1000, 9000)];
        $numero = ++$this->seriesProveedor[$proveedorId][1];
        $compraId = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedorId,
            'almacen_id' => $almacenId,
            'orden_compra_id' => $ocId,
            'tipo_comprobante' => 'FACTURA',
            'serie' => $this->seriesProveedor[$proveedorId][0],
            'numero' => (string) $numero,
            'fecha_emision' => $dia->toDateString(),
            'fecha_vencimiento_pago' => $dia->copy()->addDays($proveedor->dias_credito)->toDateString(),
            'moneda_id' => $moneda,
            'tipo_cambio' => $tc,
            'subtotal' => $subtotal,
            'igv' => $igv,
            'total' => $subtotal + $igv,
            'saldo' => $subtotal + $igv,
            'estado' => 'REGISTRADA',
            'estado_pago' => 'PENDIENTE',
            'user_id' => $this->usuarios['almacen'][$almacenId],
        ] + $this->ts($fecha));
        $ref = $this->seriesProveedor[$proveedorId][0].'-'.$numero;

        $detalles = [];
        $cuarentena = $dia->diffInDays($this->hoy) <= 3 && $this->chance(0.5);
        foreach ($lineas as $l) {
            $unidades = ($l['cajas'] + $l['bonif']) * $l['pres']['factor'];
            $costo = $l['subtotal'] * $tc / $unidades;

            $lote = $this->loteReutilizable($l['producto'], $dia);
            if ($lote === null) {
                $vence = $this->chance(0.05) ? $dia->copy()->addMonths(mt_rand(3, 5)) : $dia->copy()->addMonths(mt_rand(9, 36));
                $libera = $cuarentena ? $dia->copy()->addDays(5) : $dia;
                $lote = $this->crearLote($l['producto'], $vence->toDateString(), $dia->copy()->subMonths(mt_rand(1, 4))->toDateString(), $proveedorId, $costo, $libera->toDateString());
            }

            $this->mover($fecha, $almacenId, $lote, 'COMPRA', 'compra', $compraId, $ref, $unidades, 0, $costo, $this->usuarios['almacen'][$almacenId]);
            $this->preciosActualizados[$proveedorId][$l['producto']] = $l['precio_soles'];

            $detalles[] = [
                'compra_id' => $compraId,
                'orden_compra_detalle_id' => $l['oc_detalle'],
                'producto_id' => $l['producto'],
                'producto_presentacion_id' => $l['pres']['id'],
                'lote_id' => $lote,
                'numero_lote' => $this->lotes[$lote]['numero'],
                'fecha_vencimiento' => $this->lotes[$lote]['vence'],
                'cantidad' => $l['cajas'],
                'factor' => $l['pres']['factor'],
                'cantidad_unidades' => $unidades,
                'bonificacion' => $l['bonif'],
                'precio_unitario' => $l['precio'],
                'descuento' => $l['descuento'],
                'costo_unitario' => round($costo, 6),
                'subtotal' => $l['subtotal'],
            ] + $this->ts($fecha);
        }
        $this->insertarMasivo('compra_detalles', $detalles);
    }

    /** 15 % de las veces el proveedor entrega un lote que ya existe (si vence en más de 6 meses). */
    private function loteReutilizable(int $producto, Carbon $dia): ?int
    {
        if (! $this->chance(0.15)) {
            return null;
        }
        $limite = $dia->copy()->addMonths(6)->toDateString();
        foreach (array_reverse($this->lotesProducto[$producto] ?? []) as $lote) {
            if ($this->lotes[$lote]['vence'] > $limite) {
                return $lote;
            }
        }

        return null;
    }

    // =====================================================================
    // Transferencias
    // =====================================================================

    private function transferenciasDelDia(Carbon $dia): void
    {
        $enTransito = $dia->diffInDays($this->hoy) <= 1;

        foreach ($this->almacenes as $destino => $almacen) {
            if ($destino === $this->principal) {
                continue;
            }
            $fecha = $this->momento();
            $lineas = [];
            foreach ($this->productos as $productoId => $p) {
                $saldoDestino = $this->saldo[$destino][$productoId] ?? 0;
                if ($saldoDestino >= $p['min'] * 1.5) {
                    continue;
                }
                $libre = $this->disponible($this->principal, $productoId, $fecha) - $p['min'] * 2;
                $cantidad = floor(min($p['min'] * 4 - $saldoDestino, $libre));
                if ($cantidad < 1) {
                    continue;
                }
                foreach ($this->asignarFefo($this->principal, $productoId, 1, $cantidad, $fecha) as [$lote, $unidades]) {
                    $lineas[] = [$productoId, $lote, $unidades];
                }
                if (count($lineas) >= 60) {
                    break;
                }
            }
            if (! $lineas) {
                continue;
            }

            $serie = $this->serie('TRANSFERENCIA', $this->principal);
            [, $ref] = $this->numerar($serie);
            $transferenciaId = DB::table('transferencias')->insertGetId([
                'serie_id' => $serie->id,
                'numero' => $ref,
                'fecha' => $fecha,
                'almacen_origen_id' => $this->principal,
                'almacen_destino_id' => $destino,
                'estado' => $enTransito ? 'EN_TRANSITO' : 'RECIBIDA',
                'user_id' => $this->usuarios['almacen'][$this->principal],
                'recibido_por' => $enTransito ? null : $this->usuarios['almacen'][$destino],
                'recibido_at' => $enTransito ? null : $fecha,
            ] + $this->ts($fecha));

            $detalles = [];
            foreach ($lineas as [$productoId, $lote, $unidades]) {
                $costo = $this->mover($fecha, $this->principal, $lote, 'TRANSF_SALIDA', 'transferencia', $transferenciaId, $ref, 0, $unidades, null, $this->usuarios['almacen'][$this->principal]);
                if (! $enTransito) {
                    $this->mover($fecha, $destino, $lote, 'TRANSF_ENTRADA', 'transferencia', $transferenciaId, $ref, $unidades, 0, $costo, $this->usuarios['almacen'][$destino]);
                }
                $detalles[] = [
                    'transferencia_id' => $transferenciaId, 'producto_id' => $productoId, 'lote_id' => $lote,
                    'cantidad' => $unidades, 'cantidad_recibida' => $enTransito ? null : $unidades,
                ] + $this->ts($fecha);
            }
            $this->insertarMasivo('transferencia_detalles', $detalles);
        }
    }

    // =====================================================================
    // Ventas
    // =====================================================================

    private function ventasDelDia(Carbon $dia): void
    {
        foreach ($this->almacenes as $almacenId => $almacen) {
            $lambda = ($almacenId === $this->principal ? 6 : 4) * $this->escala();
            $cantidad = $this->poisson($lambda);
            for ($i = 0; $i < $cantidad; $i++) {
                $this->crearVenta($almacenId);
                if ($this->chance(0.01)) {
                    $this->crearNotaCredito($almacenId);
                }
            }
        }
    }

    private function crearVenta(int $almacenId): void
    {
        $fecha = $this->momento();
        $cliente = (! empty($this->clientes[$almacenId]) && $this->chance(0.8)) ? $this->elegir($this->clientes[$almacenId]) : $this->clienteVarios;
        $esPublico = $cliente->tipo_cliente === 'PUBLICO';
        $vendedor = $cliente->vendedor_id ?? $this->elegir($this->vendedores[$almacenId]);
        $lista = $cliente->lista_precio_id ?? $this->listaDefecto;

        $conStock = array_keys(array_filter($this->saldo[$almacenId] ?? [], fn ($s) => $s > 0));
        $elegidos = $this->elegirVarios($conStock, $esPublico ? mt_rand(1, 3) : mt_rand(2, 10));

        $lineas = [];
        foreach ($elegidos as $productoId) {
            $presentaciones = $this->presentaciones[$productoId];
            if ($esPublico) {
                $pres = $presentaciones[$this->chance(0.7) ? 0 : min(1, count($presentaciones) - 1)];
                $cantidad = $pres['factor'] == 1 ? mt_rand(1, 20) : mt_rand(1, 3);
            } else {
                $pres = $this->chance(0.7) ? end($presentaciones) : $presentaciones[max(0, count($presentaciones) - 2)];
                $cantidad = $pres['factor'] >= 50 ? mt_rand(1, 3) : mt_rand(1, 10);
            }

            $precio = $this->preciosLista[$lista][$pres['id']] ?? $pres['precio'];
            $costo = $this->costoPromedio($almacenId, $productoId);
            foreach ($this->asignarFefo($almacenId, $productoId, $pres['factor'], $cantidad, $fecha) as [$lote, $n]) {
                $bruto = $n * $precio;
                $descuento = $this->chance(0.05) ? round($bruto * 0.03, 2) : 0.0;
                $total = round($bruto - $descuento, 2);
                $gravado = $this->productos[$productoId]['igv'] === '10';
                $subtotal = $gravado ? round($total / (1 + self::IGV), 2) : $total;
                $lineas[] = [
                    'producto_id' => $productoId,
                    'producto_presentacion_id' => $pres['id'],
                    'lote_id' => $lote,
                    'cantidad' => $n,
                    'factor' => $pres['factor'],
                    'cantidad_unidades' => $n * $pres['factor'],
                    'precio_unitario' => $precio,
                    'descuento' => $descuento,
                    'tipo_afectacion_igv' => $this->productos[$productoId]['igv'],
                    'costo_unitario' => round($costo, 6),
                    'subtotal' => $subtotal,
                    'igv' => round($total - $subtotal, 2),
                    'total' => $total,
                ];
            }
        }
        if (! $lineas) {
            return;
        }

        $tipo = $cliente->tipo_documento === 'RUC' ? 'FACTURA' : 'BOLETA';
        $serie = $this->serie($tipo, $almacenId);
        [$numero, $ref] = $this->numerar($serie);
        $credito = $cliente->condicion_pago === 'CREDITO';
        $anulada = $this->chance(0.015);
        $total = round(array_sum(array_column($lineas, 'total')), 2);

        $pedidoId = (! $esPublico && $this->chance(0.3)) ? $this->crearPedidoFacturado($almacenId, $cliente, $vendedor, $lista, $lineas, $fecha) : null;

        $ventaId = DB::table('ventas')->insertGetId([
            'serie_id' => $serie->id,
            'tipo_comprobante' => $tipo,
            'serie' => $serie->serie,
            'numero' => $numero,
            'pedido_id' => $pedidoId,
            'cliente_id' => $cliente->id,
            'cliente_direccion_id' => $cliente->direccion_id,
            'vendedor_id' => $vendedor,
            'almacen_id' => $almacenId,
            'fecha_emision' => $fecha,
            'fecha_vencimiento' => Carbon::parse($fecha)->addDays($credito ? (int) $cliente->dias_credito : 0)->toDateString(),
            'condicion_pago' => $credito ? 'CREDITO' : 'CONTADO',
            'moneda_id' => $this->pen,
            'tipo_cambio' => 1,
            'op_gravada' => round(array_sum(array_map(fn ($l) => $l['tipo_afectacion_igv'] === '10' ? $l['subtotal'] : 0, $lineas)), 2),
            'op_exonerada' => round(array_sum(array_map(fn ($l) => $l['tipo_afectacion_igv'] === '20' ? $l['subtotal'] : 0, $lineas)), 2),
            'op_inafecta' => round(array_sum(array_map(fn ($l) => $l['tipo_afectacion_igv'] === '30' ? $l['subtotal'] : 0, $lineas)), 2),
            'descuento' => round(array_sum(array_column($lineas, 'descuento')), 2),
            'igv' => round(array_sum(array_column($lineas, 'igv')), 2),
            'total' => $total,
            'saldo' => $anulada ? 0 : $total,
            'costo_total' => round(array_sum(array_map(fn ($l) => $l['costo_unitario'] * $l['cantidad_unidades'], $lineas)), 2),
            'estado' => $anulada ? 'ANULADA' : 'EMITIDA',
            'estado_pago' => 'PENDIENTE',
            'user_id' => $this->usuarios['caja'][$almacenId],
        ] + $this->ts($fecha));

        $usuario = $this->usuarios['caja'][$almacenId];
        foreach ($lineas as &$l) {
            $l['venta_id'] = $ventaId;
            $l += $this->ts($fecha);
            $this->mover($fecha, $almacenId, $l['lote_id'], 'VENTA', 'venta', $ventaId, $ref, 0, $l['cantidad_unidades'], null, $usuario);
        }
        unset($l);
        $this->insertarMasivo('venta_detalles', $lineas);

        if ($anulada) {
            foreach ($lineas as $l) {
                $this->mover($fecha, $almacenId, $l['lote_id'], 'ANULACION', 'venta', $ventaId, $ref, $l['cantidad_unidades'], 0, $l['costo_unitario'], $usuario);
            }

            return;
        }

        $this->ventasRecientes[$almacenId][] = ['id' => $ventaId, 'cliente' => $cliente, 'vendedor' => $vendedor, 'lineas' => $lineas, 'credito' => $credito];
        if (count($this->ventasRecientes[$almacenId]) > 60) {
            array_shift($this->ventasRecientes[$almacenId]);
        }
    }

    private function crearPedidoFacturado(int $almacenId, object $cliente, int $vendedor, int $lista, array $lineas, string $fechaVenta): int
    {
        $fecha = Carbon::parse($fechaVenta)->subDays(mt_rand(0, 2))->subHours(2)->toDateTimeString();
        $serie = $this->serie('PEDIDO', $almacenId);
        [, $ref] = $this->numerar($serie);

        $agrupado = [];
        foreach ($lineas as $l) {
            $k = $l['producto_presentacion_id'];
            $agrupado[$k] ??= ['producto_id' => $l['producto_id'], 'producto_presentacion_id' => $k, 'cantidad' => 0, 'factor' => $l['factor'], 'cantidad_atendida' => 0, 'precio_unitario' => $l['precio_unitario'], 'descuento' => 0, 'tipo_afectacion_igv' => $l['tipo_afectacion_igv'], 'subtotal' => 0, 'igv' => 0, 'total' => 0];
            $agrupado[$k]['cantidad'] += $l['cantidad'];
            $agrupado[$k]['cantidad_atendida'] += $l['cantidad'];
            $agrupado[$k]['descuento'] += $l['descuento'];
            $agrupado[$k]['subtotal'] += $l['subtotal'];
            $agrupado[$k]['igv'] += $l['igv'];
            $agrupado[$k]['total'] += $l['total'];
        }
        $subtotal = round(array_sum(array_column($lineas, 'subtotal')), 2);
        $total = round(array_sum(array_column($lineas, 'total')), 2);

        $pedidoId = DB::table('pedidos_venta')->insertGetId([
            'serie_id' => $serie->id,
            'numero' => $ref,
            'fecha' => $fecha,
            'cliente_id' => $cliente->id,
            'cliente_direccion_id' => $cliente->direccion_id,
            'vendedor_id' => $vendedor,
            'almacen_id' => $almacenId,
            'lista_precio_id' => $lista,
            'moneda_id' => $this->pen,
            'tipo_cambio' => 1,
            'condicion_pago' => $cliente->condicion_pago === 'CREDITO' ? 'CREDITO' : 'CONTADO',
            'dias_credito' => $cliente->condicion_pago === 'CREDITO' ? (int) $cliente->dias_credito : 0,
            'tipo' => 'PEDIDO',
            'valido_hasta' => Carbon::parse($fecha)->addDays(7)->toDateString(),
            'subtotal' => $subtotal,
            'descuento' => round(array_sum(array_column($lineas, 'descuento')), 2),
            'igv' => round($total - $subtotal, 2),
            'total' => $total,
            'estado' => 'FACTURADO',
            'user_id' => $this->usuarioVendedor($vendedor),
            'aprobado_at' => $fecha,
        ] + $this->ts($fecha));

        $this->insertarMasivo('pedido_venta_detalles', array_map(fn ($d) => ['pedido_id' => $pedidoId] + $d + $this->ts($fecha), array_values($agrupado)));

        return $pedidoId;
    }

    private array $usuariosVendedor = [];

    private function usuarioVendedor(int $vendedor): ?int
    {
        return $this->usuariosVendedor[$vendedor] ??= DB::table('vendedores')->where('id', $vendedor)->value('user_id');
    }

    private function crearNotaCredito(int $almacenId): void
    {
        if (empty($this->ventasRecientes[$almacenId])) {
            return;
        }
        $indice = array_rand($this->ventasRecientes[$almacenId]);
        $venta = $this->ventasRecientes[$almacenId][$indice];
        unset($this->ventasRecientes[$almacenId][$indice]);

        $fecha = $this->momento();
        $devueltas = [];
        foreach ($this->elegirVarios($venta['lineas'], mt_rand(1, 2)) as $l) {
            $n = (float) mt_rand(1, (int) max(1, $l['cantidad']));
            $total = round($n * $l['precio_unitario'], 2);
            $subtotal = $l['tipo_afectacion_igv'] === '10' ? round($total / (1 + self::IGV), 2) : $total;
            $devueltas[] = array_merge($l, [
                'cantidad' => $n,
                'cantidad_unidades' => $n * $l['factor'],
                'descuento' => 0,
                'subtotal' => $subtotal,
                'igv' => round($total - $subtotal, 2),
                'total' => $total,
            ] + $this->ts($fecha));
        }

        $serie = $this->serie('NOTA_CREDITO', $almacenId);
        [$numero, $ref] = $this->numerar($serie);
        $total = round(array_sum(array_column($devueltas, 'total')), 2);
        $igv = round(array_sum(array_column($devueltas, 'igv')), 2);

        $ncId = DB::table('ventas')->insertGetId([
            'serie_id' => $serie->id,
            'tipo_comprobante' => 'NOTA_CREDITO',
            'serie' => $serie->serie,
            'numero' => $numero,
            'venta_referencia_id' => $venta['id'],
            'motivo_nota' => '07',
            'cliente_id' => $venta['cliente']->id,
            'cliente_direccion_id' => $venta['cliente']->direccion_id,
            'vendedor_id' => $venta['vendedor'],
            'almacen_id' => $almacenId,
            'fecha_emision' => $fecha,
            'fecha_vencimiento' => substr($fecha, 0, 10),
            'condicion_pago' => $venta['credito'] ? 'CREDITO' : 'CONTADO',
            'moneda_id' => $this->pen,
            'tipo_cambio' => 1,
            'op_gravada' => round(array_sum(array_map(fn ($l) => $l['tipo_afectacion_igv'] === '10' ? $l['subtotal'] : 0, $devueltas)), 2),
            'op_exonerada' => round(array_sum(array_map(fn ($l) => $l['tipo_afectacion_igv'] === '20' ? $l['subtotal'] : 0, $devueltas)), 2),
            'op_inafecta' => 0,
            'descuento' => 0,
            'igv' => $igv,
            'total' => $total,
            'saldo' => 0,
            'costo_total' => round(array_sum(array_map(fn ($l) => $l['costo_unitario'] * $l['cantidad_unidades'], $devueltas)), 2),
            'estado' => 'EMITIDA',
            'estado_pago' => 'PAGADO',
            'user_id' => $this->usuarios['caja'][$almacenId],
        ] + $this->ts($fecha));

        foreach ($devueltas as &$l) {
            $l['venta_id'] = $ncId;
            $this->mover($fecha, $almacenId, $l['lote_id'], 'DEVOLUCION_CLIENTE', 'venta', $ncId, $ref, $l['cantidad_unidades'], 0, $l['costo_unitario'], $this->usuarios['caja'][$almacenId]);
        }
        unset($l);
        $this->insertarMasivo('venta_detalles', $devueltas);
    }

    // =====================================================================
    // Ajustes de fin de mes
    // =====================================================================

    private function ajustesFinDeMes(Carbon $dia): void
    {
        $this->reloj = $dia->copy()->setTime(20, 0);
        $hoyStr = $dia->toDateString();

        foreach ($this->almacenes as $almacenId => $almacen) {
            // Baja de lotes vencidos
            $vencidos = [];
            foreach ($this->stock[$almacenId] ?? [] as $lote => $cantidad) {
                if ($cantidad > 0 && $this->lotes[$lote]['vence'] <= $hoyStr) {
                    $vencidos[] = [$lote, $cantidad];
                }
            }
            if ($vencidos) {
                $this->crearAjuste($almacenId, 'VENCIDO', $vencidos, 'Baja de lotes vencidos');
            }

            // Mermas
            $mermas = [];
            $conStock = array_keys(array_filter($this->saldo[$almacenId] ?? [], fn ($s) => $s > 5));
            foreach ($this->elegirVarios($conStock, mt_rand(1, 3)) as $productoId) {
                $asignacion = $this->asignarFefo($almacenId, $productoId, 1, mt_rand(1, 3), $hoyStr);
                if ($asignacion) {
                    $mermas[] = $asignacion[0];
                }
            }
            if ($mermas) {
                $this->crearAjuste($almacenId, $this->elegir(['MERMA', 'ROTURA']), $mermas, 'Mermas detectadas en inventario mensual');
            }
        }
    }

    /** @param list<array{0:int,1:float}> $salidas [lote, cantidad] */
    private function crearAjuste(int $almacenId, string $motivo, array $salidas, string $observacion): void
    {
        $fecha = $this->momento();
        $serie = $this->serie('AJUSTE', $almacenId);
        [, $ref] = $this->numerar($serie);
        $ajusteId = DB::table('ajustes_inventario')->insertGetId([
            'serie_id' => $serie->id,
            'numero' => $ref,
            'fecha' => $fecha,
            'almacen_id' => $almacenId,
            'motivo' => $motivo,
            'estado' => 'APROBADO',
            'user_id' => $this->usuarios['almacen'][$almacenId],
            'aprobado_por' => $this->usuarios['gerente'],
            'observacion' => $observacion,
        ] + $this->ts($fecha));

        $detalles = [];
        foreach ($salidas as [$lote, $cantidad]) {
            $sistema = $this->stock[$almacenId][$lote];
            $costo = $this->mover($fecha, $almacenId, $lote, 'AJUSTE_SALIDA', 'ajuste_inventario', $ajusteId, $ref, 0, $cantidad, null, $this->usuarios['almacen'][$almacenId]);
            $detalles[] = [
                'ajuste_id' => $ajusteId,
                'producto_id' => $this->lotes[$lote]['producto_id'],
                'lote_id' => $lote,
                'cantidad_sistema' => $sistema,
                'cantidad_fisica' => $sistema - $cantidad,
                'diferencia' => -$cantidad,
                'costo_unitario' => round($costo, 6),
            ] + $this->ts($fecha);
        }
        $this->insertarMasivo('ajuste_detalles', $detalles);
    }

    // =====================================================================
    // Pedidos pendientes (reservan stock)
    // =====================================================================

    private function pedidosPendientes(): void
    {
        foreach ($this->almacenes as $almacenId => $almacen) {
            $clientes = array_values(array_filter($this->clientes[$almacenId] ?? [], fn ($c) => $c->tipo_cliente !== 'PUBLICO'));
            if (! $clientes) {
                continue;
            }
            $estados = array_merge(array_fill(0, mt_rand(3, 5), ['PEDIDO', 'APROBADO']), [['PEDIDO', 'BORRADOR'], ['COTIZACION', 'BORRADOR'], ['COTIZACION', 'BORRADOR']]);

            foreach ($estados as [$tipo, $estado]) {
                $this->reloj = $this->hoy->copy()->subDays(mt_rand(0, 2))->setTime(mt_rand(8, 17), 0);
                $fecha = $this->momento();
                $cliente = $this->elegir($clientes);
                $lista = $cliente->lista_precio_id ?? $this->listaDefecto;
                $conStock = array_keys(array_filter($this->saldo[$almacenId] ?? [], fn ($s) => $s > 0));

                $detalles = [];
                foreach ($this->elegirVarios($conStock, mt_rand(2, 8)) as $productoId) {
                    $pres = end($this->presentaciones[$productoId]);
                    $asignacion = $this->asignarFefo($almacenId, $productoId, $pres['factor'], mt_rand(1, 3), $fecha);
                    $cantidad = array_sum(array_column($asignacion, 1));
                    if ($cantidad <= 0) {
                        continue;
                    }
                    $reservas = [];
                    if ($estado === 'APROBADO') {
                        foreach ($asignacion as [$lote, $n]) {
                            $this->reservada[$almacenId][$lote] = ($this->reservada[$almacenId][$lote] ?? 0) + $n * $pres['factor'];
                            $reservas[] = [$lote, $n * $pres['factor']];
                        }
                    }
                    $precio = $this->preciosLista[$lista][$pres['id']] ?? $pres['precio'];
                    $total = round($cantidad * $precio, 2);
                    $subtotalLinea = $this->productos[$productoId]['igv'] === '10' ? round($total / (1 + self::IGV), 2) : $total;
                    $detalles[] = [
                        'producto_id' => $productoId, 'producto_presentacion_id' => $pres['id'], 'cantidad' => $cantidad,
                        'factor' => $pres['factor'], 'precio_unitario' => $precio, 'descuento' => 0,
                        'tipo_afectacion_igv' => $this->productos[$productoId]['igv'],
                        'subtotal' => $subtotalLinea, 'igv' => round($total - $subtotalLinea, 2), 'total' => $total,
                        '_reservas' => $reservas,
                    ];
                }
                if (! $detalles) {
                    continue;
                }

                $serie = $this->serie($tipo === 'COTIZACION' ? 'COTIZACION_VENTA' : 'PEDIDO', $almacenId);
                [, $ref] = $this->numerar($serie);
                $subtotal = round(array_sum(array_column($detalles, 'subtotal')), 2);
                $total = round(array_sum(array_column($detalles, 'total')), 2);
                $vendedor = $cliente->vendedor_id ?? $this->elegir($this->vendedores[$almacenId]);

                $pedidoId = DB::table('pedidos_venta')->insertGetId([
                    'serie_id' => $serie->id,
                    'numero' => $ref,
                    'fecha' => $fecha,
                    'cliente_id' => $cliente->id,
                    'cliente_direccion_id' => $cliente->direccion_id,
                    'vendedor_id' => $vendedor,
                    'almacen_id' => $almacenId,
                    'lista_precio_id' => $lista,
                    'moneda_id' => $this->pen,
                    'tipo_cambio' => 1,
                    'condicion_pago' => $cliente->condicion_pago === 'CREDITO' ? 'CREDITO' : 'CONTADO',
                    'dias_credito' => $cliente->condicion_pago === 'CREDITO' ? (int) $cliente->dias_credito : 0,
                    'tipo' => $tipo,
                    'valido_hasta' => Carbon::parse($fecha)->addDays(7)->toDateString(),
                    'subtotal' => $subtotal,
                    'igv' => round($total - $subtotal, 2),
                    'total' => $total,
                    'estado' => $estado,
                    'user_id' => $this->usuarioVendedor($vendedor),
                    'aprobado_at' => $estado === 'APROBADO' ? $fecha : null,
                ] + $this->ts($fecha));

                // Cada línea aprobada registra qué lotes retiene, para liberar exactamente lo reservado
                foreach ($detalles as $d) {
                    $reservas = $d['_reservas'];
                    unset($d['_reservas']);
                    $detalleId = DB::table('pedido_venta_detalles')->insertGetId(['pedido_id' => $pedidoId] + $d + $this->ts($fecha));
                    foreach ($reservas as [$lote, $unidades]) {
                        DB::table('pedido_venta_reservas')->insert([
                            'pedido_detalle_id' => $detalleId, 'almacen_id' => $almacenId, 'lote_id' => $lote, 'cantidad_unidades' => $unidades,
                        ] + $this->ts($fecha));
                    }
                }
            }
        }
    }

    // =====================================================================
    // Persistencia final
    // =====================================================================

    private function persistir(): void
    {
        $this->vaciarKardex();
        $ahora = now()->toDateTimeString();
        $hoy = $this->hoy->toDateString();

        $filas = [];
        foreach ($this->stock as $almacenId => $lotes) {
            foreach ($lotes as $lote => $cantidad) {
                $reservada = $this->reservada[$almacenId][$lote] ?? 0;
                if ($cantidad <= 0 && $reservada <= 0) {
                    continue;
                }
                $filas[] = [
                    'almacen_id' => $almacenId,
                    'lote_id' => $lote,
                    'producto_id' => $this->lotes[$lote]['producto_id'],
                    'cantidad' => round($cantidad, 3),
                    'cantidad_reservada' => round($reservada, 3),
                    'costo_unitario' => round($this->lotes[$lote]['costo'], 6),
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
        }
        $this->insertarMasivo('stock_lotes', $filas);

        // Estado de lotes
        $porEstado = ['VENCIDO' => [], 'CUARENTENA' => [], 'BLOQUEADO' => []];
        foreach ($this->lotes as $id => $info) {
            if ($info['vence'] < $hoy) {
                $porEstado['VENCIDO'][] = $id;
            } elseif ($info['libera'] > $hoy) {
                $porEstado['CUARENTENA'][] = $id;
            } elseif ($this->chance(0.01)) {
                $porEstado['BLOQUEADO'][] = $id;
            }
        }
        foreach ($porEstado as $estado => $ids) {
            foreach (array_chunk($ids, 500) as $grupo) {
                DB::table('lotes')->whereIn('id', $grupo)->update(['estado' => $estado]);
            }
        }

        // Último precio por proveedor
        foreach ($this->preciosActualizados as $proveedorId => $productos) {
            foreach ($productos as $productoId => $precio) {
                DB::table('proveedor_productos')->where(['proveedor_id' => $proveedorId, 'producto_id' => $productoId])
                    ->update(['ultimo_precio' => round($precio, 4), 'fecha_ultimo_precio' => $hoy]);
            }
        }

        $this->guardarCorrelativos();
    }
}
