<?php

namespace App\Http\Controllers\Almacen;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Http\Controllers\Concerns\RangoFechas;
use App\Http\Controllers\Controller;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Productos\Producto;
use App\Services\Inventario\EnlaceDocumento;
use App\Services\Pdf\GeneradorPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kardex valorizado de un producto: movimientos en orden cronológico con saldo de cantidad, costo promedio y valor.
 * Los saldos del kardex son por producto y almacén, por eso el saldo inicial se muestra al filtrar un almacén.
 */
class KardexController extends Controller
{
    use ExportaCsv;
    use RangoFechas;

    public const TIPOS = [
        'INVENTARIO_INICIAL', 'COMPRA', 'VENTA', 'DEVOLUCION_CLIENTE', 'DEVOLUCION_PROVEEDOR',
        'TRANSF_SALIDA', 'TRANSF_ENTRADA', 'AJUSTE_ENTRADA', 'AJUSTE_SALIDA', 'AJUSTE_COSTO', 'ANULACION',
    ];

    public function index(Request $request): Response|StreamedResponse|RespuestaHttp
    {
        $producto = is_numeric($request->input('producto_id'))
            ? Producto::query()->with('laboratorio:id,nombre')->find($request->integer('producto_id'), ['id', 'codigo', 'nombre', 'concentracion', 'laboratorio_id', 'stock_minimo'])
            : null;
        $almacenId = is_numeric($request->input('almacen_id')) ? $request->integer('almacen_id') : null;
        ['desde' => $desde, 'hasta' => $hasta] = $this->rangoFechas($request);

        $query = Kardex::query()
            ->where('producto_id', $producto?->id ?? 0)
            ->when($almacenId, fn (Builder $b) => $b->where('almacen_id', $almacenId))
            ->when(is_numeric($request->input('lote_id')), fn (Builder $b) => $b->where('lote_id', $request->integer('lote_id')))
            ->when(in_array($request->input('tipo'), self::TIPOS, true), fn (Builder $b) => $b->where('tipo_movimiento', $request->input('tipo')))
            ->when($desde !== '', fn (Builder $b) => $b->whereDate('fecha', '>=', $desde))
            ->when($hasta !== '', fn (Builder $b) => $b->whereDate('fecha', '<=', $hasta))
            ->with(['almacen:id,codigo,nombre', 'lote:id,numero_lote,fecha_vencimiento', 'usuario:id,name'])
            ->orderBy('fecha')
            ->orderBy('id');

        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 50;

        if ($producto && $this->quiereCsv($request)) {
            return $this->exportarCsv($query, "kardex-{$producto->codigo}", [
                'Fecha' => fn ($k) => $k->fecha->format('d/m/Y H:i'),
                'Almacén' => fn ($k) => $k->almacen?->nombre,
                'Movimiento' => fn ($k) => self::textoCsv($k->tipo_movimiento),
                'Documento' => fn ($k) => $k->documento_ref,
                'Lote' => fn ($k) => $k->lote?->numero_lote,
                'Entrada' => fn ($k) => (float) $k->cantidad_entrada,
                'Salida' => fn ($k) => (float) $k->cantidad_salida,
                'Saldo' => fn ($k) => (float) $k->saldo_cantidad,
                'Costo unitario' => fn ($k) => (float) $k->costo_unitario,
                'Costo total' => fn ($k) => (float) $k->costo_total,
                'Costo promedio' => fn ($k) => (float) $k->costo_promedio,
                'Saldo valorizado' => fn ($k) => (float) $k->saldo_valorizado,
                'Usuario' => fn ($k) => $k->usuario?->name,
                'Observación' => fn ($k) => $k->observacion,
            ]);
        }

        // Saldo con el que empieza el rango (último movimiento anterior), solo con un almacén elegido
        $inicial = $producto && $almacenId && $desde !== ''
            ? Kardex::query()->where('producto_id', $producto->id)->where('almacen_id', $almacenId)
                ->whereDate('fecha', '<', $desde)->orderByDesc('fecha')->orderByDesc('id')
                ->first(['saldo_cantidad', 'costo_promedio', 'saldo_valorizado'])
            : null;
        $totales = $producto
            ? (clone $query)->reorder()->toBase()->selectRaw('coalesce(sum(cantidad_entrada), 0) as entradas, coalesce(sum(cantidad_salida), 0) as salidas')->first()
            : null;

        if ($producto && $request->input('exportar') === 'pdf') {
            $movimientos = $query->limit(2001)->get();
            abort_if($movimientos->count() > 2000, 422, 'El PDF admite hasta 2000 movimientos. Acorte el período o exporte el CSV completo.');
            $pdf = app(GeneradorPdf::class);
            $contenido = $pdf->generar('pdf.kardex', [
                'producto' => $producto,
                'almacen' => $almacenId ? Almacen::find($almacenId) : null,
                'desde' => $desde,
                'hasta' => $hasta,
                'inicial' => $inicial,
                'movimientos' => $movimientos,
                'totales' => $totales,
            ], "Kardex {$producto->codigo}", ['format' => 'A4-L']);

            return $pdf->respuesta($contenido, "kardex-{$producto->codigo}", $request->boolean('descargar'));
        }

        $paginado = $query->paginate($perPage)->withQueryString();
        $paginado->getCollection()->transform(function (Kardex $k) {
            $k->setAttribute('documento_url', EnlaceDocumento::url($k->documento_type, $k->documento_id));

            return $k;
        });

        return Inertia::render('almacen/kardex/Index', [
            'producto' => $producto,
            'registros' => $paginado,
            'filtros' => [
                'producto_id' => $producto ? (string) $producto->id : '',
                'almacen_id' => $request->input('almacen_id', ''),
                'lote_id' => $request->input('lote_id', ''),
                'tipo' => $request->input('tipo', ''),
                'desde' => $desde,
                'hasta' => $hasta,
                'per_page' => $perPage,
            ],
            'inicial' => $inicial,
            'totales' => $totales ? ['entradas' => (float) $totales->entradas, 'salidas' => (float) $totales->salidas] : null,
            'almacenes' => Almacen::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'lotes' => $producto
                ? Lote::query()->where('producto_id', $producto->id)->orderByDesc('fecha_vencimiento')->get(['id', 'numero_lote', 'fecha_vencimiento'])
                : [],
            'tipos' => self::TIPOS,
        ]);
    }
}
