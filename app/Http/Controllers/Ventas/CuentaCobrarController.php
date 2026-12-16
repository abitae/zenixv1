<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Concerns\TotalesPorMoneda;
use App\Http\Controllers\Controller;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\Cobro;
use App\Models\Tesoreria\MetodoPago;
use App\Models\Ventas\Venta;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Tesoreria\CobroService;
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
 * Cuentas por cobrar: comprobantes de venta emitidos con saldo y vencimiento. Espejo de cuentas por pagar.
 * Las notas de crédito no se cobran: reducen el saldo del comprobante que modifican.
 */
class CuentaCobrarController extends Controller
{
    use ExportaCsv;
    use RangoFechas;
    use TotalesPorMoneda;

    private const DIAS_POR_VENCER = 7;

    public function index(Request $request): Response|StreamedResponse
    {
        $hoy = Carbon::today();
        $limite = $hoy->copy()->addDays(self::DIAS_POR_VENCER);
        $q = trim((string) $request->input('q', ''));
        $estado = in_array($request->input('estado'), ['', 'pendientes', 'vencidas', 'por_vencer', 'cobradas'], true)
            ? $request->input('estado')
            : 'pendientes';
        ['desde' => $desde, 'hasta' => $hasta] = $request->has('desde') || $request->has('hasta')
            ? $this->rangoFechas($request)
            : ['desde' => '', 'hasta' => ''];

        $filtrada = fn (): Builder => $this->base()
            ->buscar($q)
            ->when(is_numeric($request->input('cliente_id')), fn (Builder $b) => $b->where('cliente_id', $request->integer('cliente_id')))
            ->when(is_numeric($request->input('vendedor_id')), fn (Builder $b) => $b->where('vendedor_id', $request->integer('vendedor_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha_emision', '<=', $hasta));

        $query = $filtrada()->with([
            'cliente:id,numero_documento,razon_social',
            'vendedor:id,nombres',
            'moneda:id,codigo,simbolo',
            'cobrosAplicados' => fn ($q) => $q->orderBy('id'),
            'cobrosAplicados.cobro:id,numero,fecha,metodo_pago_id,referencia,estado',
            'cobrosAplicados.cobro.metodoPago:id,nombre',
        ]);

        $conEstado = fn (Builder $b): Builder => match ($estado) {
            'pendientes' => $this->pendientes($b),
            'vencidas' => $this->pendientes($b)->whereDate('fecha_vencimiento', '<', $hoy),
            'por_vencer' => $this->pendientes($b)->whereDate('fecha_vencimiento', '>=', $hoy)->whereDate('fecha_vencimiento', '<=', $limite),
            'cobradas' => $b->where('saldo', '<=', 0),
            default => $b,
        };
        $conEstado($query);

        $sort = in_array($request->input('sort'), ['fecha_emision', 'fecha_vencimiento', 'total', 'saldo'], true) ? $request->input('sort') : 'fecha_vencimiento';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderBy('id'), 'cuentas-por-cobrar', [
                'Comprobante' => fn ($v) => $v->numero_completo,
                'Tipo' => fn ($v) => self::textoCsv($v->tipo_comprobante),
                'Cliente' => fn ($v) => $v->cliente?->razon_social,
                'Documento' => fn ($v) => $v->cliente?->numero_documento,
                'Vendedor' => fn ($v) => $v->vendedor?->nombres,
                'Emisión' => fn ($v) => self::fechaCsv($v->fecha_emision),
                'Vencimiento' => fn ($v) => self::fechaCsv($v->fecha_vencimiento),
                'Días para vencer' => fn ($v) => $v->fecha_vencimiento && (float) $v->saldo > 0 ? (int) $hoy->diffInDays(Carbon::parse($v->fecha_vencimiento), false) : '',
                'Moneda' => fn ($v) => $v->moneda?->codigo,
                'Total' => fn ($v) => $v->total,
                'Cobrado' => fn ($v) => round((float) $v->cobrosAplicados->filter(fn ($a) => $a->cobro?->estado !== 'ANULADO')->sum('monto'), 2),
                'Saldo' => fn ($v) => $v->saldo,
                'Estado de pago' => fn ($v) => self::textoCsv($v->estado_pago),
            ]);
        }

        return Inertia::render('ventas/cuentas-cobrar/Index', [
            'registros' => $query->orderByRaw('fecha_vencimiento is null')->orderBy($sort, $dir)->orderBy('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $estado,
                'cliente_id' => $request->input('cliente_id', ''),
                'vendedor_id' => $request->input('vendedor_id', ''),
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
                'vencidas' => $this->pendientes($filtrada())->whereDate('fecha_vencimiento', '<', $hoy)->count(),
                'por_vencer' => $this->pendientes($filtrada())->whereDate('fecha_vencimiento', '>=', $hoy)->whereDate('fecha_vencimiento', '<=', $limite)->count(),
                'cobradas' => $filtrada()->where('saldo', '<=', 0)->count(),
                'todas' => $filtrada()->count(),
            ],
            'diasPorVencer' => self::DIAS_POR_VENCER,
            'clientes' => Cliente::query()->whereIn('id', $this->pendientes($this->base())->select('cliente_id'))->orderBy('razon_social')->get(['id', 'razon_social']),
            'vendedores' => Vendedor::query()->orderBy('nombres')->get(['id', 'nombres']),
            'metodosPago' => MetodoPago::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'requiere_referencia']),
        ]);
    }

    public function cobrar(Request $request, Venta $venta, CobroService $servicio): RedirectResponse
    {
        $cobro = $servicio->registrar($venta, $this->validarCobro($request, ['monto' => ['required', 'numeric', 'gt:0']]), $request->user());
        $venta->refresh();
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => (float) $venta->saldo <= 0
                ? "Cobro {$cobro->numero} registrado: {$venta->numero_completo} quedó cancelado."
                : "Cobro a cuenta {$cobro->numero} registrado. Saldo de {$venta->numero_completo}: ".number_format((float) $venta->saldo, 2).'.',
        ]);

        return back();
    }

    public function cobrarVarios(Request $request, CobroService $servicio): RedirectResponse
    {
        $datos = $this->validarCobro($request, [
            'aplicaciones' => ['required', 'array', 'min:1', 'max:50'],
            'aplicaciones.*.venta_id' => ['required', 'integer', 'distinct'],
            'aplicaciones.*.monto' => ['required', 'numeric', 'gte:0'],
        ]);
        $cobro = $servicio->registrarVarios($datos['aplicaciones'], $datos, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cobro {$cobro->numero} por ".number_format((float) $cobro->monto, 2).' aplicado a '.$cobro->aplicaciones()->count().' comprobantes.']);

        return back();
    }

    private function validarCobro(Request $request, array $reglas): array
    {
        return $request->validate([
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'metodo_pago_id' => ['required', 'integer', Rule::exists('metodos_pago', 'id')->where('activo', true)],
            'referencia' => [
                Rule::requiredIf(fn () => (bool) MetodoPago::query()->whereKey($request->integer('metodo_pago_id'))->value('requiere_referencia')),
                'nullable', 'string', 'max:50',
            ],
            'vendedor_id' => ['nullable', 'integer', Rule::exists('vendedores', 'id')],
            'observacion' => ['nullable', 'string', 'max:255'],
            ...$reglas,
        ], [
            'fecha.before_or_equal' => 'La fecha del cobro no puede ser futura.',
            'referencia.required' => 'Indique el N° de operación para este método de pago.',
            'aplicaciones.required' => 'Seleccione al menos un comprobante.',
        ], [
            'metodo_pago_id' => 'método de pago',
            'referencia' => 'N° de operación',
            'observacion' => 'observación',
            'aplicaciones.*.monto' => 'monto',
        ]);
    }

    public function cobroPdf(Request $request, Cobro $cobro, GeneradorPdf $pdf): RespuestaHttp
    {
        $cobro->load([
            'cliente:id,tipo_documento,numero_documento,razon_social',
            'vendedor:id,nombres',
            'moneda:id,codigo,nombre,simbolo',
            'metodoPago:id,nombre',
            'usuario:id,name',
            'aplicaciones' => fn ($q) => $q->orderBy('id'),
            'aplicaciones.venta:id,tipo_comprobante,serie,numero,fecha_emision,total,saldo',
        ]);
        $contenido = $pdf->generar('pdf.cobro', ['cobro' => $cobro], "Recibo de cobro {$cobro->numero}");

        return $pdf->respuesta($contenido, $cobro->numero, $request->boolean('descargar'));
    }

    public function anularCobro(Cobro $cobro, CobroService $servicio): RedirectResponse
    {
        $servicio->anular($cobro);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cobro {$cobro->numero} anulado; se restituyó el saldo."]);

        return back();
    }

    /** Comprobantes vigentes que generan deuda del cliente. */
    private function base(): Builder
    {
        return Venta::query()->comprobantes()->where('estado', 'EMITIDA');
    }

    private function pendientes(Builder $query): Builder
    {
        return $query->where('saldo', '>', 0);
    }

    private function resumen(Carbon $hoy, Carbon $limite): array
    {
        return $this->pendientes($this->base())
            ->join('monedas', 'monedas.id', '=', 'ventas.moneda_id')
            ->groupBy('monedas.id', 'monedas.codigo', 'monedas.simbolo')
            ->orderBy('monedas.id')
            ->selectRaw('monedas.codigo, monedas.simbolo, count(*) as documentos, count(distinct ventas.cliente_id) as clientes, sum(ventas.saldo) as saldo')
            ->selectRaw('sum(case when ventas.fecha_vencimiento < ? then ventas.saldo else 0 end) as vencido', [$hoy->toDateString()])
            ->selectRaw('sum(case when ventas.fecha_vencimiento between ? and ? then ventas.saldo else 0 end) as por_vencer', [$hoy->toDateString(), $limite->toDateString()])
            ->get()
            ->map(fn ($f) => [
                'codigo' => $f->codigo,
                'simbolo' => $f->simbolo,
                'documentos' => (int) $f->documentos,
                'clientes' => (int) $f->clientes,
                'saldo' => (float) $f->saldo,
                'vencido' => (float) $f->vencido,
                'por_vencer' => (float) $f->por_vencer,
            ])
            ->all();
    }
}
