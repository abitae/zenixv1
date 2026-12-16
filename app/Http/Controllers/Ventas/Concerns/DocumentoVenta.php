<?php

namespace App\Http\Controllers\Ventas\Concerns;

use App\Models\Inventario\Almacen;
use App\Models\Productos\Producto;
use App\Models\Terceros\Vendedor;
use App\Models\Ventas\PedidoVenta;
use App\Services\Pdf\GeneradorPdf;
use App\Services\Ventas\GuardaDocumentoVenta;
use App\Services\Ventas\OpcionesVenta;
use App\Services\Ventas\TrazabilidadVentas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Listado, formulario, detalle y PDF compartidos por cotizaciones y pedidos (tabla pedidos_venta).
 * Requiere ExportaCsv y RangoFechas en el controlador.
 */
trait DocumentoVenta
{
    abstract protected function tipo(): string;

    /** Prefijo de rutas y carpeta de páginas: cotizaciones | pedidos. */
    abstract protected function seccion(): string;

    abstract protected function etiqueta(): string;

    protected function listar(Request $request, array $estados): Response|StreamedResponse
    {
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);
        $q = trim((string) $request->input('q', ''));

        $filtrada = fn (): Builder => PedidoVenta::query()->where('tipo', $this->tipo())
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('numero', 'like', "%{$q}%")
                ->orWhere('observacion', 'like', "%{$q}%")
                ->orWhereHas('cliente', fn (Builder $c) => $c->where('razon_social', 'like', "%{$q}%")->orWhere('numero_documento', 'like', "%{$q}%"))))
            ->when(is_numeric($request->input('almacen_id')), fn (Builder $b) => $b->where('almacen_id', $request->integer('almacen_id')))
            ->when(is_numeric($request->input('vendedor_id')), fn (Builder $b) => $b->where('vendedor_id', $request->integer('vendedor_id')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta));

        $query = $filtrada()
            ->with(['cliente:id,numero_documento,razon_social', 'vendedor:id,nombres', 'almacen:id,codigo,nombre', 'moneda:id,codigo,simbolo', 'origen:id,numero', 'derivados:id,origen_id,numero,estado'])
            ->withCount('detalles')
            ->when(in_array($request->input('estado'), $estados, true), fn (Builder $b) => $b->where('estado', $request->input('estado')));

        $sort = in_array($request->input('sort'), ['numero', 'fecha', 'valido_hasta', 'total', 'estado'], true) ? $request->input('sort') : 'fecha';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        if ($this->quiereCsv($request)) {
            return $this->exportarCsv($query->orderBy($sort, $dir)->orderByDesc('id'), $this->seccion(), [
                'Número' => fn ($r) => $r->numero,
                'Fecha' => fn ($r) => self::fechaCsv($r->fecha),
                'Válido hasta' => fn ($r) => self::fechaCsv($r->valido_hasta),
                'Cliente' => fn ($r) => $r->cliente?->razon_social,
                'Documento' => fn ($r) => $r->cliente?->numero_documento,
                'Vendedor' => fn ($r) => $r->vendedor?->nombres,
                'Almacén' => fn ($r) => $r->almacen?->nombre,
                'Condición' => fn ($r) => self::textoCsv($r->condicion_pago),
                'Moneda' => fn ($r) => $r->moneda?->codigo,
                'Total' => fn ($r) => $r->total,
                'Estado' => fn ($r) => self::textoCsv($r->estado),
                'Ítems' => fn ($r) => $r->detalles_count,
            ]);
        }

        return Inertia::render("ventas/{$this->seccion()}/Index", [
            'registros' => $query->orderBy($sort, $dir)->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $q,
                'estado' => $request->input('estado', ''),
                'almacen_id' => $request->input('almacen_id', ''),
                'vendedor_id' => $request->input('vendedor_id', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
            ],
            'conteo' => $filtrada()->selectRaw('estado, count(*) as cantidad')->groupBy('estado')->pluck('cantidad', 'estado'),
            'almacenes' => Almacen::query()->where('permite_venta', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'vendedores' => Vendedor::query()->orderBy('nombres')->get(['id', 'nombres']),
        ]);
    }

    protected function formulario(Request $request, ?PedidoVenta $documento, OpcionesVenta $opciones): Response
    {
        return Inertia::render("ventas/{$this->seccion()}/Formulario", [
            'documento' => $documento ? $this->paraFormulario($documento, $opciones) : null,
            ...$opciones->catalogos($request->user()->almacen_defecto_id),
        ]);
    }

    private function paraFormulario(PedidoVenta $d, OpcionesVenta $opciones): array
    {
        $d->load(['detalles' => fn ($q) => $q->orderBy('id'), 'cliente']);
        $productos = $opciones->productos(
            Producto::withTrashed()->whereIn('id', $d->detalles->pluck('producto_id'))->get(),
            $d->lista_precio_id,
            $d->almacen_id,
        )->keyBy('id');

        return [
            ...$d->only(['id', 'numero', 'estado', 'cliente_id', 'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'lista_precio_id', 'moneda_id', 'condicion_pago', 'dias_credito', 'observacion']),
            'tipo_cambio' => (float) $d->tipo_cambio,
            'fecha' => $d->fecha?->toDateString(),
            'valido_hasta' => $d->valido_hasta?->toDateString(),
            'version' => GuardaDocumentoVenta::version($d),
            'cliente' => $d->cliente ? $opciones->cliente($d->cliente) : null,
            'items' => $d->detalles->map(fn ($l) => [
                'id' => $l->id,
                'origen_detalle_id' => $l->origen_detalle_id,
                'producto_id' => $l->producto_id,
                'producto_presentacion_id' => $l->producto_presentacion_id,
                'cantidad' => (float) $l->cantidad,
                'precio_unitario' => (float) $l->precio_unitario,
                'descuento' => (float) $l->descuento,
                'producto' => $productos[$l->producto_id] ?? null,
            ])->values(),
        ];
    }

    protected function validarDocumento(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date'],
            'valido_hasta' => ['nullable', 'date', 'after_or_equal:fecha'],
            'cliente_id' => ['required', 'integer', Rule::exists('clientes', 'id')->whereNull('deleted_at')],
            'cliente_direccion_id' => ['nullable', 'integer'],
            'vendedor_id' => ['nullable', 'integer', Rule::exists('vendedores', 'id')->where('activo', true)],
            'almacen_id' => ['required', 'integer', Rule::exists('almacenes', 'id')->where('activo', true)->where('permite_venta', true)],
            'lista_precio_id' => ['nullable', 'integer', Rule::exists('listas_precio', 'id')],
            'moneda_id' => ['required', 'integer', Rule::exists('monedas', 'id')->where('activo', true)],
            'tipo_cambio' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'condicion_pago' => ['required', Rule::in(['CONTADO', 'CREDITO'])],
            'dias_credito' => ['nullable', 'integer', 'min:0', 'max:365'],
            'observacion' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.origen_detalle_id' => ['nullable', 'integer'],
            'items.*.producto_id' => ['required', 'integer'],
            'items.*.producto_presentacion_id' => ['required', 'integer', 'distinct'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.precio_unitario' => ['required', 'numeric', 'gte:0', 'max:99999999'],
            'items.*.descuento' => ['nullable', 'numeric', 'gte:0'],
        ], [
            'items.required' => 'Agregue al menos un producto.',
            'items.*.producto_presentacion_id.distinct' => 'La presentación está repetida.',
        ], [
            'valido_hasta' => 'válido hasta',
            'cliente_id' => 'cliente',
            'almacen_id' => 'almacén de despacho',
            'moneda_id' => 'moneda',
            'condicion_pago' => 'condición de pago',
            'items.*.cantidad' => 'cantidad',
            'items.*.precio_unitario' => 'precio',
            'items.*.descuento' => 'descuento',
        ]);
    }

    /** Documento con relaciones, disponible por línea en el almacén y trazabilidad. */
    protected function detalle(PedidoVenta $d, OpcionesVenta $opciones, TrazabilidadVentas $trazabilidad): array
    {
        $d->load([
            'cliente:id,tipo_documento,numero_documento,razon_social,direccion_fiscal,telefono,email,bloqueado,limite_credito',
            'direccionEntrega:id,nombre,direccion',
            'vendedor:id,codigo,nombres',
            'almacen:id,codigo,nombre',
            'listaPrecio:id,nombre',
            'moneda:id,codigo,simbolo',
            'usuario:id,name',
            'aprobador:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,concentracion,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
            'detalles.reservas.lote:id,numero_lote,fecha_vencimiento',
        ]);
        $disponible = $opciones->disponibles($d->detalles->pluck('producto_id')->unique()->values()->all(), $d->almacen_id);

        return [
            ...$d->toArray(),
            'detalles' => $d->detalles->map(fn ($l) => [
                ...$l->toArray(),
                'disponible' => (float) ($disponible[$l->producto_id] ?? 0),
                'reservado' => round((float) $l->reservas->sum('cantidad_unidades'), 3),
            ]),
            'trazabilidad' => $trazabilidad->desdeDocumento($d),
        ];
    }

    protected function generarPdf(Request $request, PedidoVenta $d, GeneradorPdf $pdf): RespuestaHttp
    {
        $d->load([
            'cliente', 'direccionEntrega', 'vendedor:id,nombres', 'almacen:id,nombre,direccion', 'moneda', 'usuario:id,name',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
        ]);
        $contenido = $pdf->generar('pdf.documento-venta', ['d' => $d], "{$this->etiqueta()} {$d->numero}");

        return $pdf->respuesta($contenido, $d->numero, $request->boolean('descargar'));
    }

    protected function ok(string $mensaje, PedidoVenta $documento): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return to_route("ventas.{$this->seccion()}.show", $documento);
    }

    protected function exigirTipo(PedidoVenta $documento): void
    {
        abort_unless($documento->tipo === $this->tipo(), 404);
    }
}
