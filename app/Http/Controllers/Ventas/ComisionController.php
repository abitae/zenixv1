<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Models\Comisiones\Comision;
use App\Models\Comisiones\LiquidacionComision;
use App\Models\Terceros\Vendedor;
use App\Services\Ventas\ComisionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comisiones de vendedores (en moneda base) y sus liquidaciones: BORRADOR → APROBADA → PAGADA.
 */
class ComisionController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    public function __construct(private ComisionService $servicio) {}

    public function index(Request $request): Response|StreamedResponse
    {
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);
        $estado = in_array($request->input('estado'), ['', 'PENDIENTE', 'LIQUIDADA', 'ANULADA'], true) ? $request->input('estado') : 'PENDIENTE';

        $query = Comision::query()
            ->with(['vendedor:id,nombres', 'venta:id,tipo_comprobante,serie,numero,fecha_emision,cliente_id', 'venta.cliente:id,razon_social', 'ventaDetalle:id,producto_id', 'ventaDetalle.producto:id,nombre', 'liquidacion:id,numero,estado'])
            ->when(is_numeric($request->input('vendedor_id')), fn (Builder $b) => $b->where('vendedor_id', $request->integer('vendedor_id')))
            ->when($estado !== '', fn (Builder $b) => $b->where('estado', $estado))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('created_at', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('created_at', '<=', $hasta));

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderByDesc('id'), 'comisiones', [
                'Fecha' => fn ($c) => self::fechaCsv($c->created_at),
                'Vendedor' => fn ($c) => $c->vendedor?->nombres,
                'Comprobante' => fn ($c) => $c->venta?->numero_completo,
                'Cliente' => fn ($c) => $c->venta?->cliente?->razon_social,
                'Producto' => fn ($c) => $c->ventaDetalle?->producto?->nombre,
                'Origen' => fn ($c) => $c->cobro_aplicacion_id ? 'Cobro' : 'Emisión',
                'Base' => fn ($c) => $c->base_calculo,
                'Porcentaje' => fn ($c) => $c->porcentaje,
                'Comisión' => fn ($c) => $c->monto,
                'Estado' => fn ($c) => self::textoCsv($c->estado),
                'Liquidación' => fn ($c) => $c->liquidacion?->numero,
            ]);
        }

        return Inertia::render('ventas/comisiones/Index', [
            'registros' => $query->orderByDesc('id')->paginate(in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20)->withQueryString(),
            'filtros' => [
                'q' => '',
                'estado' => $estado,
                'vendedor_id' => $request->input('vendedor_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => 'id',
                'dir' => 'desc',
                'per_page' => (int) $request->input('per_page', 20),
            ],
            // Pendientes por vendedor (lo que entraría en la próxima liquidación)
            'pendientes' => Comision::query()->where('estado', ComisionService::PENDIENTE)->whereNull('liquidacion_id')
                ->join('vendedores', 'vendedores.id', '=', 'comisiones.vendedor_id')
                ->groupBy('vendedores.id', 'vendedores.nombres')
                ->selectRaw('vendedores.id, vendedores.nombres, count(*) as cantidad, sum(comisiones.monto) as monto, min(comisiones.created_at) as desde')
                ->orderBy('vendedores.nombres')->get()
                ->map(fn ($f) => ['id' => $f->id, 'nombres' => $f->nombres, 'cantidad' => (int) $f->cantidad, 'monto' => round((float) $f->monto, 2), 'desde' => substr((string) $f->desde, 0, 10)]),
            'liquidaciones' => LiquidacionComision::query()->with('vendedor:id,nombres')->withCount('comisiones')->orderByDesc('id')->limit(50)->get(),
            'vendedores' => Vendedor::query()->orderBy('nombres')->get(['id', 'nombres']),
        ]);
    }

    public function liquidar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'vendedor_id' => ['required', 'integer', Rule::exists('vendedores', 'id')],
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date', 'after_or_equal:desde'],
        ], [], ['vendedor_id' => 'vendedor']);
        $liquidacion = $this->servicio->liquidar((int) $datos['vendedor_id'], $datos['desde'], $datos['hasta'], $request->user());

        return $this->ok("Liquidación {$liquidacion->numero} generada por ".number_format((float) $liquidacion->total_comision, 2).'.', $liquidacion);
    }

    public function show(LiquidacionComision $liquidacion): Response
    {
        $liquidacion->load([
            'vendedor:id,codigo,nombres,base_comision,comision_porcentaje',
            'usuario:id,name',
            'comisiones' => fn ($q) => $q->orderBy('id'),
            'comisiones.venta:id,tipo_comprobante,serie,numero,fecha_emision,cliente_id',
            'comisiones.venta.cliente:id,razon_social',
            'comisiones.ventaDetalle:id,producto_id',
            'comisiones.ventaDetalle.producto:id,nombre',
        ]);

        return Inertia::render('ventas/comisiones/Liquidacion', [
            'liquidacion' => [
                ...$liquidacion->toArray(),
                'comisiones' => $liquidacion->comisiones->map(fn ($c) => [
                    ...$c->only(['id', 'base_calculo', 'porcentaje', 'monto', 'estado', 'cobro_aplicacion_id']),
                    'comprobante' => $c->venta?->numero_completo,
                    'venta_id' => $c->venta_id,
                    'nota' => $c->venta?->tipo_comprobante === 'NOTA_CREDITO',
                    'cliente' => $c->venta?->cliente?->razon_social,
                    'producto' => $c->ventaDetalle?->producto?->nombre,
                    'fecha' => $c->created_at?->toDateString(),
                ]),
            ],
        ]);
    }

    public function ajustar(Request $request, LiquidacionComision $liquidacion): RedirectResponse
    {
        $datos = $request->validate(['ajustes' => ['required', 'numeric', 'between:-999999,999999']], [], ['ajustes' => 'ajustes']);
        $this->servicio->ajustar($liquidacion, (float) $datos['ajustes']);

        return $this->ok('Ajustes de la liquidación actualizados.', $liquidacion);
    }

    public function aprobar(LiquidacionComision $liquidacion): RedirectResponse
    {
        $this->servicio->aprobar($liquidacion);

        return $this->ok("Liquidación {$liquidacion->numero} aprobada.", $liquidacion);
    }

    public function pagar(Request $request, LiquidacionComision $liquidacion): RedirectResponse
    {
        $datos = $request->validate(['fecha_pago' => ['required', 'date', 'before_or_equal:today']], [], ['fecha_pago' => 'fecha de pago']);
        $this->servicio->pagar($liquidacion, $datos['fecha_pago']);

        return $this->ok("Liquidación {$liquidacion->numero} pagada.", $liquidacion);
    }

    public function descartar(LiquidacionComision $liquidacion): RedirectResponse
    {
        $this->servicio->descartar($liquidacion);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Liquidación {$liquidacion->numero} descartada; sus comisiones volvieron a pendientes."]);

        return to_route('ventas.comisiones.index');
    }

    private function ok(string $mensaje, LiquidacionComision $liquidacion): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route('ventas.liquidaciones.show', $liquidacion);
    }
}
