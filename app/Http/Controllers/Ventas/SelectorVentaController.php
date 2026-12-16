<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\Productos\Producto;
use App\Models\Terceros\Cliente;
use App\Models\Ventas\PedidoVenta;
use App\Models\Ventas\Venta;
use App\Services\Ventas\OpcionesVenta;
use App\Services\Ventas\PedidoVentaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Búsquedas de los formularios de venta. Paginadas de 25 en 25 con {data, mas} (como SelectorCompraController),
 * salvo productos, que devuelve los 20 primeros resultados.
 */
class SelectorVentaController extends Controller
{
    public function __construct(private OpcionesVenta $opciones) {}

    public function clientes(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();
        $pagina = Cliente::query()->where('activo', true)
            ->when($q !== '', fn (Builder $c) => $c->where(fn (Builder $w) => $w->where('razon_social', 'like', "%{$q}%")
                ->orWhere('numero_documento', 'like', "%{$q}%")))
            ->orderBy('razon_social')->orderBy('id')
            ->simplePaginate(25);

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Cliente $c) => $this->opciones->cliente($c))->values(),
            'mas' => $pagina->hasMorePages(),
        ]);
    }

    public function productos(Request $request): JsonResponse
    {
        $productos = Producto::query()->activos()
            ->buscar(trim((string) $request->input('q')))
            ->orderBy('nombre')->limit(20)->get();

        return response()->json($this->opciones->productos(
            $productos,
            $request->integer('lista_precio_id') ?: null,
            $request->integer('almacen_id') ?: null,
        ));
    }

    /** Pedidos aprobados o parciales por facturar. */
    public function pedidos(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();
        $pagina = PedidoVenta::query()->pedidos()->whereIn('estado', PedidoVentaService::FACTURABLES)
            ->with('cliente:id,razon_social,numero_documento')
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('numero', 'like', "%{$q}%")
                ->orWhereHas('cliente', fn (Builder $c) => $c->where('razon_social', 'like', "%{$q}%")->orWhere('numero_documento', 'like', "%{$q}%"))))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->simplePaginate(25, ['id', 'numero', 'fecha', 'valido_hasta', 'cliente_id']);

        return response()->json([
            'data' => collect($pagina->items())->map(fn (PedidoVenta $p) => [
                'id' => $p->id,
                'numero' => $p->numero,
                'fecha' => $p->fecha?->toDateString(),
                'fecha_entrega' => $p->valido_hasta?->toDateString(),
                'cliente' => ['razon_social' => $p->cliente?->razon_social],
            ])->values(),
            'mas' => $pagina->hasMorePages(),
        ]);
    }

    /** Comprobantes vigentes que admiten nota de crédito. */
    public function comprobantes(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();
        $pagina = Venta::query()->comprobantes()->where('estado', 'EMITIDA')
            ->with('cliente:id,razon_social,numero_documento')
            ->buscar($q)
            ->orderByDesc('fecha_emision')->orderByDesc('id')
            ->simplePaginate(25, ['id', 'serie', 'numero', 'fecha_emision', 'cliente_id']);

        return response()->json([
            'data' => collect($pagina->items())->map(fn (Venta $v) => [
                'id' => $v->id,
                'numero' => $v->numero_completo,
                'fecha' => $v->fecha_emision?->toDateString(),
                'fecha_entrega' => null,
                'cliente' => ['razon_social' => $v->cliente?->razon_social],
            ])->values(),
            'mas' => $pagina->hasMorePages(),
        ]);
    }
}
