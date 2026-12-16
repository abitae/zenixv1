<?php

namespace App\Models\Ventas;

use App\Models\Comisiones\Comision;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\ClienteDireccion;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\CobroAplicacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Comprobante de venta. tipo_comprobante: FACTURA, BOLETA, NOTA_CREDITO, NOTA_VENTA.
 * Las notas de crédito apuntan a la venta que modifican con venta_referencia_id.
 * Importes: total incluye IGV; op_gravada/op_exonerada/op_inafecta son bases sin IGV.
 */
#[Table('ventas')]
#[Fillable([
    'serie_id', 'tipo_comprobante', 'serie', 'numero', 'pedido_id', 'venta_referencia_id', 'motivo_nota', 'cliente_id',
    'cliente_direccion_id', 'vendedor_id', 'almacen_id', 'fecha_emision', 'fecha_vencimiento', 'condicion_pago',
    'moneda_id', 'tipo_cambio', 'op_gravada', 'op_exonerada', 'op_inafecta', 'descuento', 'igv', 'total', 'saldo',
    'costo_total', 'estado', 'estado_pago', 'user_id', 'observacion',
])]
class Venta extends Model
{
    /** Serie y número formateados (F001-000123) en toda serialización. */
    protected $appends = ['numero_completo'];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'fecha_emision' => 'datetime',
            'fecha_vencimiento' => 'date',
            'tipo_cambio' => 'decimal:4',
            'op_gravada' => 'decimal:2',
            'op_exonerada' => 'decimal:2',
            'op_inafecta' => 'decimal:2',
            'descuento' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
            'saldo' => 'decimal:2',
            'costo_total' => 'decimal:2',
        ];
    }

    public function serieDocumento(): BelongsTo
    {
        return $this->belongsTo(Serie::class, 'serie_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_id');
    }

    /** Comprobante que modifica esta nota de crédito. */
    public function referencia(): BelongsTo
    {
        return $this->belongsTo(self::class, 'venta_referencia_id');
    }

    /** Notas de crédito emitidas sobre esta venta. */
    public function notasCredito(): HasMany
    {
        return $this->hasMany(self::class, 'venta_referencia_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function direccionEntrega(): BelongsTo
    {
        return $this->belongsTo(ClienteDireccion::class, 'cliente_direccion_id');
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Vendedor::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(VentaDetalle::class);
    }

    public function cobrosAplicados(): HasMany
    {
        return $this->hasMany(CobroAplicacion::class);
    }

    public function comisiones(): HasMany
    {
        return $this->hasMany(Comision::class);
    }

    public function movimientosKardex(): MorphMany
    {
        return $this->morphMany(Kardex::class, 'documento');
    }

    /** F001-000123 */
    protected function numeroCompleto(): Attribute
    {
        return Attribute::get(fn () => $this->serie.'-'.str_pad((string) $this->numero, 6, '0', STR_PAD_LEFT));
    }

    /** Utilidad bruta = valor de venta sin IGV − costo. */
    protected function utilidad(): Attribute
    {
        return Attribute::get(fn () => (float) $this->op_gravada + (float) $this->op_exonerada + (float) $this->op_inafecta - (float) $this->costo_total);
    }

    #[Scope]
    protected function emitidas(Builder $query): void
    {
        $query->where('estado', 'EMITIDA');
    }

    /** Facturas y boletas (excluye notas de crédito). */
    #[Scope]
    protected function comprobantes(Builder $query): void
    {
        $query->whereIn('tipo_comprobante', ['FACTURA', 'BOLETA', 'NOTA_VENTA']);
    }

    /** Búsqueda por número (F001-000123, F001-123 o solo 123) o por cliente (razón social o documento). */
    #[Scope]
    protected function buscar(Builder $query, string $texto): void
    {
        $texto = trim($texto);
        if ($texto === '') {
            return;
        }
        $query->where(function (Builder $w) use ($texto) {
            if (preg_match('/^([A-Za-z0-9]{1,4})-0*(\d+)$/', $texto, $m)) {
                $w->where(fn (Builder $n) => $n->where('serie', strtoupper($m[1]))->where('numero', (int) $m[2]));
            } elseif (ctype_digit($texto)) {
                $w->where('numero', (int) $texto);
            } else {
                $w->where('serie', strtoupper($texto));
            }
            $w->orWhereHas('cliente', fn (Builder $c) => $c->where('razon_social', 'like', "%{$texto}%")->orWhere('numero_documento', 'like', "%{$texto}%"));
        });
    }

    #[Scope]
    protected function pendientesDeCobro(Builder $query): void
    {
        $query->where('estado', 'EMITIDA')->where('saldo', '>', 0);
    }
}
