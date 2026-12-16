<?php

namespace App\Services\Inventario;

use App\Models\Configuracion\Empresa;
use App\Models\Inventario\AjusteInventario;
use App\Models\Inventario\Lote;
use App\Models\Inventario\Transferencia;
use App\Models\Productos\Producto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Alertas del almacén: productos bajo el stock mínimo, lotes por vencer o vencidos con stock,
 * transferencias en tránsito y ajustes por aprobar.
 */
class PendientesAlmacen
{
    /** Días de alerta de vencimiento configurados en la empresa. */
    public static function diasAlerta(): int
    {
        return (int) (Empresa::actual()?->dias_alerta_vencimiento ?? 90);
    }

    /** Contadores ligeros para el sidebar. @return array<string, int> */
    public function contadores(): array
    {
        return [
            'bajo_minimo' => $this->bajoMinimo()->count(),
            'lotes_vencidos' => $this->lotesConStock()->whereDate('fecha_vencimiento', '<', now()->toDateString())->count(),
            'transferencias_en_transito' => Transferencia::query()->where('estado', 'EN_TRANSITO')->count(),
            'ajustes_por_aprobar' => AjusteInventario::query()->where('estado', 'BORRADOR')->count(),
        ];
    }

    /** @return array<string, int> */
    public function bandeja(): array
    {
        $hoy = now()->toDateString();

        return [
            ...$this->contadores(),
            'lotes_por_vencer' => $this->lotesConStock()
                ->whereDate('fecha_vencimiento', '>=', $hoy)
                ->whereDate('fecha_vencimiento', '<=', now()->addDays(self::diasAlerta())->toDateString())
                ->count(),
            'lotes_cuarentena' => $this->lotesConStock()->where('estado', 'CUARENTENA')->count(),
            'dias_alerta' => self::diasAlerta(),
        ];
    }

    /** Productos activos con mínimo definido y stock por debajo en algún almacén activo (el mínimo es por almacén). */
    public function bajoMinimo(): Builder
    {
        return Producto::query()
            ->where('activo', true)
            ->where('stock_minimo', '>', 0)
            ->whereRaw(self::fueraDeNivel('stock_minimo', '>').' > 0');
    }

    /** Lotes que todavía tienen unidades en algún almacén. */
    public function lotesConStock(): Builder
    {
        return Lote::query()->whereHas('stock', fn (Builder $s) => $s->where('cantidad', '>', 0));
    }

    /**
     * Subconsulta: cantidad de almacenes activos (o solo el elegido) donde el nivel del producto se cumple contra su stock.
     * fueraDeNivel('stock_minimo', '>') → almacenes con stock por debajo del mínimo.
     */
    public static function fueraDeNivel(string $nivel, string $operador, ?int $almacenId = null): string
    {
        $almacenes = $almacenId ? 'a.id = '.(int) $almacenId : 'a.activo = 1';

        return "(select count(*) from almacenes a where {$almacenes} and productos.{$nivel} {$operador} "
            .'(select coalesce(sum(s.cantidad), 0) from stock_lotes s where s.producto_id = productos.id and s.almacen_id = a.id))';
    }
}
