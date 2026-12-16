<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Concerns\TotalesPorMoneda;
use App\Http\Controllers\Controller;
use App\Models\Compras\Compra;
use App\Models\Terceros\Proveedor;
use App\Models\Tesoreria\MetodoPago;
use App\Models\Tesoreria\Pago;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Tesoreria\PagoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cuentas por pagar: comprobantes de compra registrados con su saldo pendiente y vencimiento.
 * Las notas de crédito no generan deuda (se aplican sobre el comprobante que modifican), por eso no se listan.
 */
class CuentaPagarController extends Controller
{
    use ExportaCsv;
    use RangoFechas;
    use TotalesPorMoneda;

    /** Tipos de comprobante que generan deuda con el proveedor. */
    private const TIPOS_DEUDA = ['FACTURA', 'BOLETA', 'NOTA_VENTA', 'OTRO', 'NOTA_DEBITO'];

    /** Días para considerar que un comprobante está por vencer. */
    private const DIAS_POR_VENCER = 7;

    public function index(Request $request): Response|StreamedResponse
    {
        $hoy = Carbon::today();
        $limite = $hoy->copy()->addDays(self::DIAS_POR_VENCER);
        $q = trim((string) $request->input('q', ''));
        $estado = in_array($request->input('estado'), ['', 'pendientes', 'vencidas', 'por_vencer', 'pagadas'], true)
            ? $request->input('estado')
            : 'pendientes';

        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        // Búsqueda, proveedor y fechas: se aplican al listado y a los contadores de las pestañas
        $filtrada = fn (): Builder => $this->base()
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhereRaw("concat(serie, '-', numero) like ?", ["%{$q}%"])
                ->orWhereHas('proveedor', fn (Builder $p) => $p
                    ->where('razon_social', 'like', "%{$q}%")
                    ->orWhere('numero_documento', 'like', "%{$q}%"))
                ->orWhereHas('ordenCompra', fn (Builder $o) => $o->where('numero', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('proveedor_id')), fn (Builder $b) => $b->where('proveedor_id', $request->integer('proveedor_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '<=', $hasta));

        $query = $filtrada()->with([
            'proveedor:id,numero_documento,razon_social',
            'moneda:id,codigo,simbolo',
            'ordenCompra:id,numero',
            'pagosAplicados' => fn ($q) => $q->orderBy('id'),
            'pagosAplicados.pago:id,numero,fecha,metodo_pago_id,referencia,estado',
            'pagosAplicados.pago.metodoPago:id,nombre',
        ]);

        $conEstado = fn (Builder $b): Builder => match ($estado) {
            'pendientes' => $this->pendientes($b),
            'vencidas' => $this->pendientes($b)->whereDate('fecha_vencimiento_pago', '<', $hoy),
            'por_vencer' => $this->pendientes($b)->whereDate('fecha_vencimiento_pago', '>=', $hoy)->whereDate('fecha_vencimiento_pago', '<=', $limite),
            'pagadas' => $b->where('estado_pago', 'PAGADO'),
            default => $b,
        };
        $conEstado($query);

        $sort = in_array($request->input('sort'), ['fecha_emision', 'fecha_vencimiento_pago', 'total', 'saldo'], true) ? $request->input('sort') : 'fecha_vencimiento_pago';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        // Sin fecha de vencimiento van al final al ordenar por vencimiento
        if ($sort === 'fecha_vencimiento_pago') {
            $query->orderByRaw('fecha_vencimiento_pago is null');
        }

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderBy('id'), 'cuentas-por-pagar', [
                'Comprobante' => fn ($c) => "{$c->serie}-{$c->numero}",
                'Tipo' => fn ($c) => self::textoCsv($c->tipo_comprobante),
                'Proveedor' => fn ($c) => $c->proveedor?->razon_social,
                'RUC' => fn ($c) => $c->proveedor?->numero_documento,
                'Orden de compra' => fn ($c) => $c->ordenCompra?->numero,
                'Emisión' => fn ($c) => self::fechaCsv($c->fecha_emision),
                'Vencimiento' => fn ($c) => self::fechaCsv($c->fecha_vencimiento_pago),
                'Días para vencer' => fn ($c) => $c->fecha_vencimiento_pago && $c->estado_pago !== 'PAGADO'
                    ? (int) $hoy->diffInDays(Carbon::parse($c->fecha_vencimiento_pago), false)
                    : '',
                'Moneda' => fn ($c) => $c->moneda?->codigo,
                'Total' => fn ($c) => $c->total,
                'Pagado' => fn ($c) => round((float) $c->total - (float) $c->saldo, 2),
                'Saldo' => fn ($c) => $c->saldo,
                'Estado de pago' => fn ($c) => self::textoCsv($c->estado_pago),
            ]);
        }

        return Inertia::render('compras/cuentas-pagar/Index', [
            'registros' => $query->orderBy($sort, $dir)->orderBy('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $estado,
                'proveedor_id' => $request->input('proveedor_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'resumen' => $this->resumen($hoy, $limite),
            'totales' => $this->totalesPorMoneda($conEstado($filtrada()), ['total', 'saldo']),
            'conteo' => [
                'pendientes' => $this->pendientes($filtrada())->count(),
                'vencidas' => $this->pendientes($filtrada())->whereDate('fecha_vencimiento_pago', '<', $hoy)->count(),
                'por_vencer' => $this->pendientes($filtrada())->whereDate('fecha_vencimiento_pago', '>=', $hoy)->whereDate('fecha_vencimiento_pago', '<=', $limite)->count(),
                'pagadas' => $filtrada()->where('estado_pago', 'PAGADO')->count(),
                'todas' => $filtrada()->count(),
            ],
            'diasPorVencer' => self::DIAS_POR_VENCER,
            'proveedores' => Proveedor::query()->whereIn('id', $this->base()->select('proveedor_id'))
                ->orderBy('razon_social')->get(['id', 'razon_social']),
            'metodosPago' => MetodoPago::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'requiere_referencia']),
        ]);
    }

    /** Registra un pago a cuenta o la cancelación del saldo de un comprobante. */
    public function pagar(Request $request, Compra $compra, PagoService $servicio): RedirectResponse
    {
        $pago = $servicio->registrar($compra, $this->validarPago($request, [
            'monto' => ['required', 'numeric', 'gt:0'],
        ]), $request->user());
        $compra->refresh();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $compra->estado_pago === 'PAGADO'
                ? "Pago {$pago->numero} registrado: {$compra->numero_completo} quedó cancelado."
                : "Pago a cuenta {$pago->numero} registrado. Saldo de {$compra->numero_completo}: ".number_format((float) $compra->saldo, 2).'.',
        ]);

        return back();
    }

    /** Un pago para varios comprobantes del mismo proveedor y moneda. */
    public function pagarVarios(Request $request, PagoService $servicio): RedirectResponse
    {
        $datos = $this->validarPago($request, [
            'aplicaciones' => ['required', 'array', 'min:1', 'max:50'],
            'aplicaciones.*.compra_id' => ['required', 'integer', 'distinct'],
            'aplicaciones.*.monto' => ['required', 'numeric', 'gte:0'],
        ]);

        $pago = $servicio->registrarVarios($datos['aplicaciones'], $datos, $request->user());
        $cancelados = $pago->aplicaciones()->whereHas('compra', fn (Builder $c) => $c->where('estado_pago', 'PAGADO'))->count();
        $aplicados = $pago->aplicaciones()->count();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Pago {$pago->numero} por ".number_format((float) $pago->monto, 2)." aplicado a {$aplicados} comprobantes"
                .($cancelados ? " ({$cancelados} quedaron cancelados)." : '.'),
        ]);

        return back();
    }

    /**
     * Datos comunes de un pago (fecha, método, N° de operación y observación) más las reglas propias.
     *
     * @param  array<string, mixed>  $reglas
     * @return array<string, mixed>
     */
    private function validarPago(Request $request, array $reglas): array
    {
        return $request->validate([
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'metodo_pago_id' => ['required', 'integer', Rule::exists('metodos_pago', 'id')->where('activo', true)],
            'referencia' => [
                Rule::requiredIf(fn () => (bool) MetodoPago::query()->whereKey($request->integer('metodo_pago_id'))->value('requiere_referencia')),
                'nullable', 'string', 'max:50',
            ],
            'observacion' => ['nullable', 'string', 'max:255'],
            ...$reglas,
        ], [
            'fecha.before_or_equal' => 'La fecha del pago no puede ser futura.',
            'referencia.required' => 'Indique el N° de operación para este método de pago.',
            'aplicaciones.required' => 'Seleccione al menos un comprobante.',
        ], [
            'metodo_pago_id' => 'método de pago',
            'referencia' => 'N° de operación',
            'observacion' => 'observación',
            'aplicaciones.*.monto' => 'monto',
        ]);
    }

    /** Constancia de pago en PDF (vista previa; ?descargar=1 para descargar). */
    public function pagoPdf(Request $request, Pago $pago, GeneradorPdf $pdf): RespuestaHttp
    {
        $pago->load([
            'proveedor:id,numero_documento,razon_social,direccion',
            'moneda:id,codigo,nombre,simbolo',
            'metodoPago:id,nombre',
            'usuario:id,name',
            'aplicaciones' => fn ($q) => $q->orderBy('id'),
            'aplicaciones.compra:id,tipo_comprobante,serie,numero,fecha_emision,total,saldo',
        ]);

        $contenido = $pdf->generar('pdf.pago', ['pago' => $pago], "Constancia de pago {$pago->numero}");

        return $pdf->respuesta($contenido, $pago->numero, $request->boolean('descargar'));
    }

    /** Anula un pago y devuelve el monto al saldo del comprobante. */
    public function anularPago(Pago $pago, PagoService $servicio): RedirectResponse
    {
        $servicio->anular($pago);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Pago {$pago->numero} anulado; se restituyó el saldo."]);

        return back();
    }

    /** Comprobantes vigentes que generan deuda. */
    private function base(): Builder
    {
        return Compra::query()
            ->where('estado', '!=', 'ANULADA')
            ->whereIn('tipo_comprobante', self::TIPOS_DEUDA);
    }

    private function pendientes(Builder $query): Builder
    {
        return $query->where('estado_pago', '!=', 'PAGADO')->where('saldo', '>', 0);
    }

    /** Saldos pendientes por moneda: total, vencido y por vencer. */
    private function resumen(Carbon $hoy, Carbon $limite): array
    {
        return $this->pendientes($this->base())
            ->join('monedas', 'monedas.id', '=', 'compras.moneda_id')
            ->groupBy('monedas.id', 'monedas.codigo', 'monedas.simbolo')
            ->orderBy('monedas.id')
            ->selectRaw('monedas.codigo, monedas.simbolo, count(*) as documentos, count(distinct compras.proveedor_id) as proveedores, sum(compras.saldo) as saldo')
            ->selectRaw('sum(case when compras.fecha_vencimiento_pago < ? then compras.saldo else 0 end) as vencido', [$hoy->toDateString()])
            ->selectRaw('sum(case when compras.fecha_vencimiento_pago between ? and ? then compras.saldo else 0 end) as por_vencer', [$hoy->toDateString(), $limite->toDateString()])
            ->get()
            ->map(fn ($f) => [
                'codigo' => $f->codigo,
                'simbolo' => $f->simbolo,
                'documentos' => (int) $f->documentos,
                'proveedores' => (int) $f->proveedores,
                'saldo' => (float) $f->saldo,
                'vencido' => (float) $f->vencido,
                'por_vencer' => (float) $f->por_vencer,
            ])
            ->all();
    }
}
