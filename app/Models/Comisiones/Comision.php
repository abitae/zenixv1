<?php

namespace App\Models\Comisiones;

use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\CobroAplicacion;
use App\Models\Ventas\Venta;
use App\Models\Ventas\VentaDetalle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comisión de un vendedor. estado: PENDIENTE, LIQUIDADA, ANULADA. Monto negativo = ajuste por nota de crédito.
 */
#[Table('comisiones')]
#[Fillable([
    'vendedor_id', 'venta_id', 'venta_detalle_id', 'cobro_aplicacion_id', 'regla_comision_id', 'base_calculo',
    'porcentaje', 'monto', 'estado', 'liquidacion_id',
])]
class Comision extends Model
{
    protected function casts(): array
    {
        return ['base_calculo' => 'decimal:2', 'porcentaje' => 'decimal:2', 'monto' => 'decimal:2'];
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function ventaDetalle(): BelongsTo
    {
        return $this->belongsTo(VentaDetalle::class);
    }

    public function cobroAplicacion(): BelongsTo
    {
        return $this->belongsTo(CobroAplicacion::class);
    }

    public function regla(): BelongsTo
    {
        return $this->belongsTo(ReglaComision::class, 'regla_comision_id');
    }

    public function liquidacion(): BelongsTo
    {
        return $this->belongsTo(LiquidacionComision::class, 'liquidacion_id');
    }
}
