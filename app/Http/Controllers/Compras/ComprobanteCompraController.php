<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Concerns\TotalesPorMoneda;
use App\Http\Controllers\Controller;
use App\Models\Compras\Compra;
use App\Models\Compras\OrdenCompra;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\TipoCambio;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Lote;
use App\Models\Inventario\RecepcionDetalle;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Terceros\Proveedor;
use App\Services\Compras\CompraService;
use App\Services\Compras\TrazabilidadCompras;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comprobantes de compra (boletas, facturas, notas de venta y otros documentos de proveedores).
 * Con orden de compra facturan lo recibido por el almacén; sin orden (compra directa) ingresan la mercadería.
 */
class ComprobanteCompraController extends Controller
{
    use ExportaCsv;
    use RangoFechas;
    use TotalesPorMoneda;

    public function __construct(private CompraService $servicio) {}

    public function index(Request $request): Response|StreamedResponse
    {
        $q = trim((string) $request->input('q', ''));
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        // Búsqueda, tipo, proveedor, almacén y fechas: se aplican al listado, a los contadores y a los totales
        $filtrada = fn (): Builder => Compra::query()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhereRaw("concat(serie, '-', numero) like ?", ["%{$q}%"])
                ->orWhereHas('proveedor', fn (Builder $p) => $p
                    ->where('razon_social', 'like', "%{$q}%")
                    ->orWhere('numero_documento', 'like', "%{$q}%"))
                ->orWhereHas('ordenCompra', fn (Builder $o) => $o->where('numero', 'like', "%{$q}%"))))
            ->when($request->filled('tipo'), fn (Builder $b) => $b->where('tipo_comprobante', $request->input('tipo')))
            ->when(is_numeric($request->input('proveedor_id')), fn (Builder $b) => $b->where('proveedor_id', $request->integer('proveedor_id')))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $b) => $b->where('almacen_id', $request->integer('almacen_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '<=', $hasta));
        $conEstado = fn (Builder $b): Builder => $b->when($request->filled('estado'), fn (Builder $e) => $e->where('estado', $request->input('estado')));

        $query = $conEstado($filtrada())
            ->with([
                'proveedor:id,numero_documento,razon_social',
                'almacen:id,codigo,nombre',
                'moneda:id,codigo,simbolo',
                'ordenCompra:id,numero',
                'usuario:id,name',
            ])
            ->withCount('detalles');

        $sort = in_array($request->input('sort'), ['fecha_emision', 'total', 'estado'], true) ? $request->input('sort') : 'fecha_emision';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderByDesc('id'), 'comprobantes-compra', [
                'Tipo' => fn ($c) => self::textoCsv($c->tipo_comprobante),
                'Comprobante' => fn ($c) => "{$c->serie}-{$c->numero}",
                'Emisión' => fn ($c) => self::fechaCsv($c->fecha_emision),
                'Proveedor' => fn ($c) => $c->proveedor?->razon_social,
                'RUC' => fn ($c) => $c->proveedor?->numero_documento,
                'Almacén' => fn ($c) => $c->almacen?->nombre,
                'Orden de compra' => fn ($c) => $c->ordenCompra?->numero,
                'Moneda' => fn ($c) => $c->moneda?->codigo,
                'Total' => fn ($c) => $c->total,
                'Saldo' => fn ($c) => $c->saldo,
                'Vence el pago' => fn ($c) => self::fechaCsv($c->fecha_vencimiento_pago),
                'Estado' => fn ($c) => self::textoCsv($c->estado),
                'Estado de pago' => fn ($c) => self::textoCsv($c->estado_pago),
            ]);
        }

        return Inertia::render('compras/comprobantes/Index', [
            'registros' => $query->orderBy($sort, $dir)->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $request->input('estado', ''),
                'tipo' => $request->input('tipo', ''),
                'proveedor_id' => $request->input('proveedor_id', ''),
                'almacen_id' => $request->input('almacen_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => $filtrada()->selectRaw('estado, count(*) as cantidad')->groupBy('estado')->pluck('cantidad', 'estado'),
            // Los anulados no suman
            'totales' => $this->totalesPorMoneda($conEstado($filtrada())->where('compras.estado', '!=', 'ANULADA'), ['total', 'saldo']),
            'proveedores' => Proveedor::query()->whereIn('id', Compra::query()->select('proveedor_id'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    public function create(Request $request): Response
    {
        $orden = $request->integer('orden') ? $this->ordenParaFormulario($request->integer('orden')) : null;

        return Inertia::render('compras/comprobantes/Formulario', [
            'orden' => $orden,
            // Órdenes con mercadería recibida que falta facturar
            'urlOrdenes' => route('compras.comprobantes.ordenes'),
            'urlProveedores' => route('compras.comprobantes.proveedores'),
            'proveedorInicial' => $orden ? Proveedor::query()->find($orden['proveedor_id'], ['id', 'numero_documento', 'razon_social', 'moneda_id', 'dias_credito']) : null,
            'almacenes' => Almacen::query()->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'almacenDefecto' => $request->user()->almacen_defecto_id
                ?? Almacen::query()->where('es_principal', true)->value('id'),
            'monedas' => Moneda::query()->where('activo', true)->orderByDesc('es_base')->get(['id', 'codigo', 'simbolo', 'es_base']),
            'tiposCambio' => Moneda::query()->where('es_base', false)->pluck('id')
                ->mapWithKeys(fn ($id) => [$id => TipoCambio::para($id, now()->toDateString())]),
            'igv' => (float) (Empresa::actual()?->igv_porcentaje ?? 18),
            'tiposConIgv' => CompraService::TIPOS_CON_IGV,
            'diasAlertaVencimiento' => (int) (Empresa::actual()?->dias_alerta_vencimiento ?? 90),
        ]);
    }

    /** Lotes ya registrados de un producto, para autocompletar el lote y su vencimiento. */
    public function lotes(Request $request): JsonResponse
    {
        $request->validate(['producto_id' => ['required', 'integer']]);

        return response()->json(Lote::query()
            ->where('producto_id', $request->integer('producto_id'))
            ->orderByDesc('fecha_vencimiento')
            ->limit(50)
            ->get(['id', 'numero_lote', 'fecha_vencimiento'])
            ->map(fn (Lote $l) => [
                'id' => $l->id,
                'numero_lote' => $l->numero_lote,
                'fecha_vencimiento' => $l->fecha_vencimiento->toDateString(),
            ]));
    }

    /** Verificación en vivo: ¿el comprobante ya está registrado para este proveedor? */
    public function existe(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer'],
            'tipo_comprobante' => ['required', 'string'],
            'serie' => ['required', 'string', 'max:10'],
            'numero' => ['required', 'string', 'max:20'],
        ]);

        $compra = Compra::query()
            ->where('proveedor_id', $datos['proveedor_id'])
            ->where('tipo_comprobante', $datos['tipo_comprobante'])
            ->where('serie', mb_strtoupper(trim($datos['serie'])))
            ->whereIn('numero', CompraService::variantesNumero($datos['numero']))
            ->first(['id', 'serie', 'numero', 'estado']);

        return response()->json(['existe' => (bool) $compra, 'id' => $compra?->id, 'estado' => $compra?->estado]);
    }

    public function store(Request $request): RedirectResponse
    {
        $compra = $this->servicio->registrar($this->validar($request), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $compra->ingresa_stock
            ? "Comprobante {$compra->numero_completo} registrado; la mercadería ingresó al almacén."
            : "Comprobante {$compra->numero_completo} registrado y vinculado a lo recibido en almacén."]);

        return to_route('compras.comprobantes.show', $compra);
    }

    public function show(Compra $comprobante, TrazabilidadCompras $trazabilidad): Response
    {
        $comprobante->load([
            'proveedor:id,numero_documento,razon_social',
            'almacen:id,codigo,nombre',
            'moneda:id,codigo,simbolo',
            'ordenCompra:id,numero',
            'usuario:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'pagosAplicados' => fn ($q) => $q->orderBy('id'),
            'pagosAplicados.pago:id,numero,fecha,metodo_pago_id,referencia,estado',
            'pagosAplicados.pago.metodoPago:id,nombre',
        ]);

        return Inertia::render('compras/comprobantes/Detalle', [
            'comprobante' => $comprobante,
            'trazabilidad' => $trazabilidad->desdeCompra($comprobante),
        ]);
    }

    public function anular(Request $request, Compra $comprobante): RedirectResponse
    {
        $this->servicio->anular($comprobante, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $comprobante->ingresa_stock
            ? "Comprobante {$comprobante->numero_completo} anulado; se retiró la mercadería del almacén."
            : "Comprobante {$comprobante->numero_completo} anulado; lo recibido queda otra vez por facturar."]);

        return to_route('compras.comprobantes.show', $comprobante);
    }

    /* ---------------------------------------------------------------- */

    /** Orden de compra con lo recibido en almacén que falta facturar, para precargar el formulario. */
    private function ordenParaFormulario(int $id): ?array
    {
        $orden = OrdenCompra::query()->where('estado', '!=', 'ANULADA')->find($id);
        if (! $orden) {
            return null;
        }

        $lineas = RecepcionDetalle::query()
            ->whereHas('recepcion', fn (Builder $r) => $r->where('orden_compra_id', $orden->id)->where('estado', 'REGISTRADA'))
            ->whereColumn('cantidad_facturada', '<', 'cantidad')
            ->with([
                'recepcion:id,numero,fecha,almacen_id',
                'ordenCompraDetalle:id,cantidad,precio_unitario,descuento',
                'lote:id,numero_lote,fecha_vencimiento',
                'producto:id,codigo,nombre,concentracion,laboratorio_id',
                'producto.laboratorio:id,nombre',
                'producto.presentaciones' => fn ($q) => $q->where('activo', true)->orderBy('factor'),
            ])
            ->orderBy('recepcion_id')
            ->orderBy('id')
            ->get();

        return [
            'id' => $orden->id,
            'numero' => $orden->numero,
            'proveedor_id' => $orden->proveedor_id,
            'almacen_id' => $lineas->first()?->recepcion->almacen_id ?? $orden->almacen_id,
            'moneda_id' => $orden->moneda_id,
            'tipo_cambio' => (float) $orden->tipo_cambio,
            'condicion_pago' => $orden->condicion_pago,
            'items' => $lineas->map(function (RecepcionDetalle $r) {
                $porFacturar = $r->porFacturar();
                $oc = $r->ordenCompraDetalle;

                return [
                    'orden_compra_detalle_id' => $r->orden_compra_detalle_id,
                    'recepcion_detalle_id' => $r->id,
                    'recepcion' => $r->recepcion->numero,
                    'producto_id' => $r->producto_id,
                    'producto_presentacion_id' => $r->producto_presentacion_id,
                    'cantidad' => $porFacturar,
                    'pendiente' => $porFacturar,
                    'bonificacion' => (float) $r->bonificacion,
                    'precio_unitario' => (float) $oc->precio_unitario,
                    // Descuento de la orden, proporcional a lo que se factura
                    'descuento' => (float) $oc->cantidad > 0 ? round((float) $oc->descuento * $porFacturar / (float) $oc->cantidad, 2) : 0,
                    'numero_lote' => $r->lote->numero_lote,
                    'fecha_vencimiento' => $r->lote->fecha_vencimiento->toDateString(),
                    'producto' => [
                        'id' => $r->producto->id,
                        'codigo' => $r->producto->codigo,
                        'nombre' => $r->producto->nombre,
                        'concentracion' => $r->producto->concentracion,
                        'laboratorio' => $r->producto->laboratorio?->nombre,
                        'presentaciones' => $r->producto->presentaciones->map(fn ($p) => [
                            'id' => $p->id,
                            'nombre' => $p->nombre,
                            'factor' => (float) $p->factor,
                            'es_compra' => (bool) $p->es_compra,
                        ])->values(),
                    ],
                ];
            })->values(),
        ];
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'orden_compra_id' => ['nullable', 'integer', Rule::exists('ordenes_compra', 'id')],
            'tipo_comprobante' => ['required', Rule::in(CompraService::TIPOS)],
            'serie' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'numero' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')],
            'fecha_emision' => ['required', 'date', 'before_or_equal:today'],
            'fecha_vencimiento_pago' => ['nullable', 'date', 'after_or_equal:fecha_emision'],
            'moneda_id' => ['required', 'integer', Rule::exists('monedas', 'id')],
            'tipo_cambio' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'observacion' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.orden_compra_detalle_id' => ['nullable', 'integer'],
            'items.*.recepcion_detalle_id' => ['nullable', 'integer'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')],
            'items.*.producto_presentacion_id' => ['required', 'integer', function (string $attr, mixed $valor, Closure $fail) use ($request) {
                $productoId = $request->input('items.'.explode('.', $attr)[1].'.producto_id');
                if (! ProductoPresentacion::query()->whereKey($valor)->where('producto_id', $productoId)->exists()) {
                    $fail('La presentación no corresponde al producto.');
                }
            }],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.bonificacion' => ['nullable', 'numeric', 'gte:0', 'max:9999999'],
            'items.*.precio_unitario' => ['required', 'numeric', 'gte:0', 'max:99999999'],
            'items.*.descuento' => ['nullable', 'numeric', 'gte:0'],
            // El lote de lo facturado desde una recepción ya está registrado
            'items.*.numero_lote' => ['required_without:items.*.recepcion_detalle_id', 'nullable', 'string', 'max:50'],
            'items.*.fecha_vencimiento' => ['required_without:items.*.recepcion_detalle_id', 'nullable', 'date', 'after:fecha_emision'],
        ], [
            'items.required' => 'Agregue al menos un producto al comprobante.',
            'serie.regex' => 'La serie solo admite letras y números.',
            'numero.regex' => 'El número solo admite dígitos.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser futura.',
            'items.*.fecha_vencimiento.after' => 'El vencimiento debe ser posterior a la emisión.',
        ], [
            'tipo_comprobante' => 'tipo de comprobante',
            'proveedor_id' => 'proveedor',
            'almacen_id' => 'almacén',
            'fecha_emision' => 'fecha de emisión',
            'fecha_vencimiento_pago' => 'vencimiento del pago',
            'moneda_id' => 'moneda',
            'tipo_cambio' => 'tipo de cambio',
            'observacion' => 'observación',
            'items.*.cantidad' => 'cantidad',
            'items.*.bonificacion' => 'bonificación',
            'items.*.precio_unitario' => 'precio',
            'items.*.descuento' => 'descuento',
            'items.*.numero_lote' => 'lote',
            'items.*.fecha_vencimiento' => 'vencimiento',
            'items.*.producto_presentacion_id' => 'presentación',
        ]);
    }
}
