<?php

namespace App\Http\Controllers\Maestros;

use App\Http\Controllers\Concerns\ExportaCsv;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Proveedor;
use App\Models\Terceros\Vendedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class TerceroController extends CatalogoController
{
    use ExportaCsv;

    /** Un importe por divisa. Crédito y metas se comparan únicamente con PEN. */
    protected function conImportes(Builder $query): Builder
    {
        $proveedor = $this->modelo === Proveedor::class;
        $vendedor = $this->modelo === Vendedor::class;
        $relacion = $proveedor ? 'compras' : 'ventas';
        $clave = $query->getModel()->{$relacion}()->getForeignKeyName();
        $campo = $vendedor ? 'total' : 'saldo';
        $alias = $vendedor ? 'ventas_mes' : 'deuda';
        $filtrar = function ($q) use ($proveedor, $vendedor) {
            $q->where('estado', $proveedor ? 'REGISTRADA' : 'EMITIDA');
            if ($vendedor) {
                $q->whereIn('tipo_comprobante', ['FACTURA', 'BOLETA', 'NOTA_VENTA'])
                    ->where('fecha_emision', '>=', now()->startOfMonth())->where('fecha_emision', '<', now()->startOfMonth()->addMonth());
            } else {
                $q->where('saldo', '>', 0);
            }
        };

        return $query->withSum(["$relacion as $alias" => function ($q) use ($filtrar) {
            $filtrar($q);
            $q->whereHas('moneda', fn ($m) => $m->where('codigo', 'PEN'));
        }], $campo)->with([$relacion => function ($q) use ($filtrar, $clave, $campo) {
            $filtrar($q);
            $q->select([$clave, 'moneda_id'])->selectRaw("sum($campo) as importe")
                ->groupBy($clave, 'moneda_id')->orderBy('moneda_id')->with('moneda:id,codigo');
        }]);
    }

    protected function exportacion(Builder $query): StreamedResponse
    {
        $proveedor = $this->modelo === Proveedor::class;
        $vendedor = $this->modelo === Vendedor::class;
        $relacion = $proveedor ? 'compras' : 'ventas';
        $texto = static fn ($v) => preg_match('/^[=+@\-\s]/u', (string) $v) ? "'".$v : $v;

        return $this->exportarCsv($query, $query->getModel()->getTable(), [
            'Documento' => fn ($r) => $texto($r->numero_documento),
            'Nombre' => fn ($r) => $texto($r->razon_social ?? $r->nombres),
            'Teléfono' => fn ($r) => $texto($r->telefono),
            'Activo' => fn ($r) => $r->activo ? 'Sí' : 'No',
            ($vendedor ? 'Ventas del mes por moneda' : 'Saldo por moneda') => fn ($r) => $r->{$relacion}->map(fn ($d) => $d->moneda->codigo.' '.number_format($d->importe, 2, '.', ''))->implode(' | '),
        ]);
    }

    private function hijos(): ?string
    {
        return match ($this->modelo) {
            Cliente::class => 'direcciones',
            Proveedor::class => 'contactos',
            default => null,
        };
    }

    private function version(Model $registro): string
    {
        $hijos = $this->hijos();

        return hash('sha256', json_encode([$registro->getAttributes(), $hijos ? $registro->{$hijos}->map(fn ($h) => $h->getAttributes())->all() : []], JSON_THROW_ON_ERROR));
    }

    protected function comprobarVersion(Model $registro, Request $request): void
    {
        if ($request->filled('version')) {
            if ($hijos = $this->hijos()) {
                $registro->load([$hijos => fn ($q) => $q->orderBy('id')->lockForUpdate()]);
            }
            if ($this->version($registro) !== $request->input('version')) {
                throw ValidationException::withMessages(['version' => 'Otro usuario modificó esta ficha. Cierre y vuelva a abrir para revisar los cambios.']);
            }
        }
    }

    public function ficha(Request $request, int $id): JsonResponse
    {
        $registro = $this->modelo::query()->findOrFail($id);
        if ($hijos = $this->hijos()) {
            $registro->load([$hijos => fn ($q) => $q->orderBy('id')]);
        }
        $version = $this->version($registro);
        if ($request->boolean('editar')) {
            return response()->json(['registro' => $registro, 'version' => $version]);
        }
        $proveedor = $registro instanceof Proveedor;
        if ($proveedor && ! $request->user()->puede('compras.comprobantes.ver')) {
            return response()->json(['registro' => $registro, 'documentos' => [], 'mas' => false, 'comisiones' => [], 'restringido' => true]);
        }
        $documentos = ($proveedor ? $registro->compras() : $registro->ventas())
            ->with('moneda:id,codigo')->orderByDesc('fecha_emision')->orderByDesc('id')
            ->simplePaginate(12, ['id', 'fecha_emision', 'tipo_comprobante', 'serie', 'numero', 'moneda_id', 'total', 'saldo', 'estado']);
        $comisiones = $registro instanceof Vendedor ? DB::table('comisiones')
            ->where('vendedor_id', $registro->id)->where('estado', '!=', 'ANULADA')
            ->selectRaw('estado, count(*) as cantidad')->groupBy('estado')->get() : [];

        return response()->json(['registro' => $registro, 'documentos' => $documentos->items(), 'mas' => $documentos->hasMorePages(), 'comisiones' => $comisiones]);
    }
}
