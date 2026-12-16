<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Concerns\TotalesPorMoneda;
use App\Http\Controllers\Controller;
use App\Models\Inventario\Almacen;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\MetodoPago;
use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\Venta;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Ventas\OpcionesVenta;
use App\Services\Ventas\PedidoVentaService;
use App\Services\Ventas\TrazabilidadVentas;
use App\Services\Ventas\VentaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comprobantes de venta (factura, boleta y nota de venta): emisión directa o desde un pedido aprobado.
 * Las notas de crédito se gestionan en NotaCreditoController.
 */
class ComprobanteVentaController extends Controller
{
    use ExportaCsv;
    use RangoFechas;
    use TotalesPorMoneda;

    public function __construct(private VentaService $servicio, private OpcionesVenta $opciones) {}

    public function index(Request $request): Response|StreamedResponse
    {
        return $this->listar($request, false);
    }

    /** Listado de comprobantes o de notas de crédito con los mismos filtros. */
    public function listar(Request $request, bool $notas): Response|StreamedResponse
    {
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);
        $q = trim((string) $request->input('q', ''));
        $tipos = $notas ? ['NOTA_CREDITO'] : array_keys(VentaService::TIPOS);

        $filtrada = fn (): Builder => Venta::query()->whereIn('tipo_comprobante', $tipos)
            ->buscar($q)
            ->when(! $notas && in_array($request->input('tipo'), $tipos, true), fn (Builder $b) => $b->where('tipo_comprobante', $request->input('tipo')))
            ->when(in_array($request->input('estado_pago'), ['PENDIENTE', 'PARCIAL', 'PAGADO'], true), fn (Builder $b) => $b->where('estado_pago', $request->input('estado_pago')))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $b) => $b->where('almacen_id', $request->integer('almacen_id')))
            ->when(is_numeric($request->input('vendedor_id')), fn (Builder $b) => $b->where('vendedor_id', $request->integer('vendedor_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '<=', $hasta));

        $query = $filtrada()
            ->with(['cliente:id,numero_documento,razon_social', 'vendedor:id,nombres', 'almacen:id,codigo,nombre', 'moneda:id,codigo,simbolo', 'pedido:id,numero', 'referencia:id,serie,numero'])
            ->when(in_array($request->input('estado'), ['EMITIDA', 'ANULADA'], true), fn (Builder $b) => $b->where('estado', $request->input('estado')));

        $sort = in_array($request->input('sort'), ['fecha_emision', 'numero', 'total', 'saldo'], true) ? $request->input('sort') : 'fecha_emision';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderByDesc('id'), $notas ? 'notas-credito' : 'comprobantes-venta', [
                'Comprobante' => fn ($v) => $v->numero_completo,
                'Tipo' => fn ($v) => self::textoCsv($v->tipo_comprobante),
                'Emisión' => fn ($v) => self::fechaCsv($v->fecha_emision),
                'Cliente' => fn ($v) => $v->cliente?->razon_social,
                'Documento' => fn ($v) => $v->cliente?->numero_documento,
                'Vendedor' => fn ($v) => $v->vendedor?->nombres,
                'Almacén' => fn ($v) => $v->almacen?->nombre,
                ($notas ? 'Modifica' : 'Pedido') => fn ($v) => $notas ? $v->referencia?->numero_completo : $v->pedido?->numero,
                'Moneda' => fn ($v) => $v->moneda?->codigo,
                'Valor de venta' => fn ($v) => round((float) $v->op_gravada + (float) $v->op_exonerada + (float) $v->op_inafecta, 2),
                'IGV' => fn ($v) => $v->igv,
                'Total' => fn ($v) => $v->total,
                'Saldo' => fn ($v) => $v->saldo,
                'Estado' => fn ($v) => self::textoCsv($v->estado),
                'Estado de pago' => fn ($v) => self::textoCsv($v->estado_pago),
            ]);
        }

        return Inertia::render($notas ? 'ventas/notas-credito/Index' : 'ventas/comprobantes/Index', [
            'registros' => $query->orderBy($sort, $dir)->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'tipo' => $request->input('tipo', ''),
                'estado' => $request->input('estado', ''),
                'estado_pago' => $request->input('estado_pago', ''),
                'almacen_id' => $request->input('almacen_id', ''),
                'vendedor_id' => $request->input('vendedor_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => $filtrada()->selectRaw('estado, count(*) as cantidad')->groupBy('estado')->pluck('cantidad', 'estado'),
            'totales' => $this->totalesPorMoneda($filtrada()->where('estado', 'EMITIDA'), ['total', 'saldo']),
            'almacenes' => Almacen::query()->where('permite_venta', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'vendedores' => Vendedor::query()->orderBy('nombres')->get(['id', 'nombres']),
        ]);
    }

    public function create(Request $request): Response
    {
        $pedido = $request->filled('pedido')
            ? PedidoVenta::query()->pedidos()->whereIn('estado', PedidoVentaService::FACTURABLES)->find($request->integer('pedido'))
            : null;

        return Inertia::render('ventas/comprobantes/Formulario', [
            'pedido' => $pedido ? $this->pedidoParaFacturar($pedido) : null,
            'tipos' => collect(VentaService::TIPOS)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'urlPedidos' => route('ventas.selector.pedidos', absolute: false),
            ...$this->opciones->catalogos($request->user()->almacen_defecto_id),
        ]);
    }

    private function pedidoParaFacturar(PedidoVenta $p): array
    {
        $p->load([
            'cliente', 'moneda:id,codigo,simbolo', 'almacen:id,codigo,nombre', 'vendedor:id,nombres',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'detalles.reservas',
        ]);

        return [
            ...$p->only(['id', 'numero', 'estado', 'cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'moneda_id', 'condicion_pago', 'dias_credito']),
            'tipo_cambio' => (float) $p->tipo_cambio,
            'cliente' => $this->opciones->cliente($p->cliente),
            'moneda' => $p->moneda,
            'almacen' => $p->almacen,
            'vendedor' => $p->vendedor,
            'detalles' => $p->detalles->filter(fn ($d) => $d->pendiente() > 0)->map(fn ($d) => [
                'id' => $d->id,
                'producto' => ['codigo' => $d->producto?->codigo, 'nombre' => $d->producto?->nombre, 'laboratorio' => $d->producto?->laboratorio?->nombre],
                'presentacion' => $d->presentacion?->nombre,
                'factor' => (float) $d->factor,
                'cantidad' => (float) $d->cantidad,
                'pendiente' => $d->pendiente(),
                'precio_unitario' => (float) $d->precio_unitario,
                'descuento' => (float) $d->descuento,
                'tipo_afectacion_igv' => $d->tipo_afectacion_igv,
                'reservado' => round((float) $d->reservas->sum('cantidad_unidades'), 3),
            ])->values(),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $desdePedido = $request->filled('pedido_id');
        $datos = $request->validate([
            'tipo_comprobante' => ['required', Rule::in(array_keys(VentaService::TIPOS))],
            'pedido_id' => ['nullable', 'integer', Rule::exists('pedidos_venta', 'id')],
            'fecha_emision' => ['required', 'date', 'before_or_equal:today'],
            'cliente_id' => [Rule::requiredIf(! $desdePedido), 'nullable', 'integer', Rule::exists('clientes', 'id')->whereNull('deleted_at')],
            'cliente_direccion_id' => ['nullable', 'integer'],
            'vendedor_id' => ['nullable', 'integer', Rule::exists('vendedores', 'id')],
            'almacen_id' => [Rule::requiredIf(! $desdePedido), 'nullable', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)->where('permite_venta', true)],
            'lista_precio_id' => ['nullable', 'integer', Rule::exists('listas_precio', 'id')],
            'moneda_id' => [Rule::requiredIf(! $desdePedido), 'nullable', 'integer', Rule::exists('monedas', 'id')->where('activo', true)],
            'tipo_cambio' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'condicion_pago' => [Rule::requiredIf(! $desdePedido), 'nullable', Rule::in(['CONTADO', 'CREDITO'])],
            'dias_credito' => ['nullable', 'integer', 'min:0', 'max:365'],
            'observacion' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.pedido_detalle_id' => [Rule::requiredIf($desdePedido), 'nullable', 'integer', 'distinct'],
            'items.*.producto_id' => [Rule::requiredIf(! $desdePedido), 'nullable', 'integer'],
            'items.*.producto_presentacion_id' => [Rule::requiredIf(! $desdePedido), 'nullable', 'integer', 'distinct'],
            'items.*.cantidad' => ['required', 'numeric', $desdePedido ? 'gte:0' : 'gt:0', 'max:9999999'],
            'items.*.precio_unitario' => [Rule::requiredIf(! $desdePedido), 'nullable', 'numeric', 'gte:0', 'max:99999999'],
            'items.*.descuento' => ['nullable', 'numeric', 'gte:0'],
        ], [
            'items.required' => 'Agregue al menos un producto.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser futura.',
            'items.*.producto_presentacion_id.distinct' => 'La presentación está repetida.',
        ], [
            'tipo_comprobante' => 'tipo de comprobante',
            'cliente_id' => 'cliente',
            'almacen_id' => 'almacén',
            'moneda_id' => 'moneda',
            'condicion_pago' => 'condición de pago',
            'items.*.cantidad' => 'cantidad',
            'items.*.precio_unitario' => 'precio',
        ]);

        $venta = $this->servicio->emitir($datos, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Comprobante {$venta->numero_completo} emitido por ".number_format((float) $venta->total, 2).'.']);

        return to_route('ventas.comprobantes.show', $venta);
    }

    public function show(Request $request, Venta $comprobante, TrazabilidadVentas $trazabilidad): Response
    {
        abort_if($comprobante->tipo_comprobante === 'NOTA_CREDITO', 404);

        return Inertia::render('ventas/comprobantes/Detalle', [
            ...$this->detalle($request, $comprobante, $trazabilidad),
            'metodosPago' => $request->user()->puede('ventas.cuentas_cobrar.ver')
                ? MetodoPago::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'requiere_referencia'])
                : null,
        ]);
    }

    /** Comprobante con líneas por lote, cobros aplicados, notas de crédito y trazabilidad. */
    public function detalle(Request $request, Venta $v, TrazabilidadVentas $trazabilidad): array
    {
        $v->load([
            'cliente:id,tipo_documento,numero_documento,razon_social,direccion_fiscal',
            'direccionEntrega:id,nombre,direccion',
            'vendedor:id,codigo,nombres',
            'almacen:id,codigo,nombre',
            'moneda:id,codigo,simbolo',
            'usuario:id,name',
            'pedido:id,numero,estado',
            'referencia:id,tipo_comprobante,serie,numero,total,saldo,estado',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'detalles.lote:id,numero_lote,fecha_vencimiento',
            'cobrosAplicados' => fn ($q) => $q->orderBy('id'),
            'cobrosAplicados.cobro:id,numero,fecha,metodo_pago_id,referencia,estado',
            'cobrosAplicados.cobro.metodoPago:id,nombre',
            'notasCredito' => fn ($q) => $q->orderBy('id'),
        ]);
        $verComisiones = $request->user()->puede('ventas.comisiones.ver');

        return [
            'comprobante' => [
                ...$v->toArray(),
                'numero_completo' => $v->numero_completo,
                'utilidad' => round($v->utilidad, 2),
                'referencia' => $v->referencia ? [...$v->referencia->toArray(), 'numero_completo' => $v->referencia->numero_completo] : null,
                'notas_credito' => $v->notasCredito->map(fn ($n) => [...$n->only(['id', 'motivo_nota', 'total', 'estado']), 'numero_completo' => $n->numero_completo, 'fecha_emision' => $n->fecha_emision?->toDateString()]),
                'motivo' => $v->motivo_nota ? VentaService::MOTIVOS_NOTA[$v->motivo_nota] ?? null : null,
            ],
            'comisiones' => $verComisiones
                ? $v->comisiones()->with('vendedor:id,nombres')->orderBy('id')->get(['id', 'vendedor_id', 'venta_detalle_id', 'cobro_aplicacion_id', 'base_calculo', 'porcentaje', 'monto', 'estado'])
                : null,
            'trazabilidad' => $trazabilidad->desdeVenta($v),
        ];
    }

    public function anular(Request $request, Venta $comprobante): RedirectResponse
    {
        abort_if($comprobante->tipo_comprobante === 'NOTA_CREDITO', 404);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:200']], [], ['motivo' => 'motivo de anulación']);
        $this->servicio->anular($comprobante, $request->user(), $datos['motivo']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Comprobante {$comprobante->numero_completo} anulado; el stock regresó al almacén."]);

        return to_route('ventas.comprobantes.show', $comprobante);
    }

    public function pdf(Request $request, Venta $comprobante, GeneradorPdf $pdf): RespuestaHttp
    {
        return self::imprimir($request, $comprobante, $pdf);
    }

    public static function imprimir(Request $request, Venta $v, GeneradorPdf $pdf): RespuestaHttp
    {
        $v->load([
            'cliente', 'direccionEntrega', 'vendedor:id,nombres', 'almacen:id,nombre,direccion', 'moneda', 'pedido:id,numero',
            'referencia:id,serie,numero',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'detalles.lote:id,numero_lote,fecha_vencimiento',
        ]);
        $contenido = $pdf->generar('pdf.comprobante-venta', ['v' => $v], $v->numero_completo);

        return $pdf->respuesta($contenido, $v->numero_completo, $request->boolean('descargar'));
    }
}
