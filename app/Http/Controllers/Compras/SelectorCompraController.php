<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Models\Compras\OrdenCompra;
use App\Models\Terceros\Proveedor;
use App\Services\Compras\CompraService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SelectorCompraController extends Controller
{
    public function recibir(Request $request): JsonResponse
    {
        return $this->ordenes($request, OrdenCompra::query()->whereIn('estado', CompraService::ORDENES_PENDIENTES));
    }

    public function facturar(Request $request): JsonResponse
    {
        return $this->ordenes($request, OrdenCompra::query()->where('estado', '!=', 'ANULADA')
            ->whereHas('recepciones', fn (Builder $r) => $r->where('estado', 'REGISTRADA')->where('estado_facturacion', '!=', 'FACTURADA')));
    }

    private function ordenes(Request $request, Builder $ordenes): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();
        $pagina = $ordenes->with('proveedor:id,razon_social')
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('numero', 'like', "%{$q}%")
                ->orWhereHas('proveedor', fn (Builder $p) => $this->buscarProveedor($p, $q))))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->simplePaginate(25, ['id', 'numero', 'fecha', 'fecha_entrega', 'proveedor_id']);

        return response()->json(['data' => $pagina->items(), 'mas' => $pagina->hasMorePages()]);
    }

    public function proveedores(Request $request): JsonResponse
    {
        $q = $request->string('q')->trim()->toString();
        $pagina = Proveedor::query()->where('activo', true)
            ->when($q !== '', fn (Builder $p) => $this->buscarProveedor($p, $q))
            ->orderBy('razon_social')->orderBy('id')
            ->simplePaginate(25, ['id', 'numero_documento', 'razon_social', 'moneda_id', 'dias_credito']);

        return response()->json(['data' => $pagina->items(), 'mas' => $pagina->hasMorePages()]);
    }

    private function buscarProveedor(Builder $query, string $q): Builder
    {
        return $query->where(fn (Builder $p) => $p->where('razon_social', 'like', "%{$q}%")
            ->orWhere('numero_documento', 'like', "%{$q}%"));
    }
}
