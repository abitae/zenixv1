<?php

namespace Tests\Feature\Ventas;

use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Lote;
use App\Models\Inventario\StockLote;
use App\Models\Productos\ListaPrecio;
use App\Models\Productos\ListaPrecioDetalle;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Vendedor;
use App\Models\Tesoreria\MetodoPago;
use App\Models\User;
use App\Models\Ventas\PedidoVenta;
use App\Services\Inventario\MovimientoInventario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Escenario común de Ventas: un almacén, un producto (unidad y caja × 10) con precio de lista S/ 118 la caja
 * (mínimo S/ 100), dos clientes (RUC y DNI), un vendedor, series y método de pago. Los precios incluyen IGV 18 %.
 */
trait PreparaVentas
{
    protected User $usuario;

    protected Moneda $soles;

    protected Almacen $almacen;

    protected Producto $producto;

    protected ProductoPresentacion $unidad;

    protected ProductoPresentacion $caja;

    protected ListaPrecio $lista;

    protected Cliente $empresa;

    protected Cliente $persona;

    protected Vendedor $vendedor;

    protected MetodoPago $efectivo;

    protected function prepararVentas(): void
    {
        $this->withoutVite();
        $this->usuario = User::factory()->administrador()->create();
        $this->actingAs($this->usuario);

        $this->soles = Moneda::create(['codigo' => 'PEN', 'nombre' => 'Soles', 'simbolo' => 'S/', 'es_base' => true, 'activo' => true]);
        $this->almacen = Almacen::create(['codigo' => 'ALM01', 'nombre' => 'Principal', 'es_principal' => true, 'permite_venta' => true]);
        $um = UnidadMedida::create(['codigo' => 'NIU', 'nombre' => 'Unidad']);
        $umCaja = UnidadMedida::create(['codigo' => 'BX', 'nombre' => 'Caja']);
        $this->producto = Producto::create(['codigo' => 'P001', 'nombre' => 'Paracetamol 500mg', 'unidad_minima_id' => $um->id, 'tipo_afectacion_igv' => '10', 'activo' => true]);
        $this->unidad = ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $um->id, 'nombre' => 'Unidad', 'factor' => 1, 'precio_venta' => 12, 'es_venta' => true, 'activo' => true]);
        $this->caja = ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $umCaja->id, 'nombre' => 'Caja x 10', 'factor' => 10, 'precio_venta' => 120, 'es_venta' => true, 'activo' => true]);

        $this->lista = ListaPrecio::create(['nombre' => 'Farmacias', 'moneda_id' => $this->soles->id, 'es_defecto' => true, 'activo' => true]);
        ListaPrecioDetalle::create(['lista_precio_id' => $this->lista->id, 'producto_presentacion_id' => $this->caja->id, 'precio' => 118, 'precio_minimo' => 100]);

        $this->vendedor = Vendedor::create(['codigo' => 'V01', 'nombres' => 'Ana Ventas', 'comision_porcentaje' => 5, 'base_comision' => 'VENTA_NETA', 'activo' => true]);
        $this->empresa = Cliente::create(['tipo_documento' => 'RUC', 'numero_documento' => '20500000001', 'razon_social' => 'Botica Central SAC', 'lista_precio_id' => $this->lista->id, 'vendedor_id' => $this->vendedor->id, 'condicion_pago' => 'CREDITO', 'dias_credito' => 30, 'limite_credito' => 0, 'activo' => true]);
        $this->persona = Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '40000001', 'razon_social' => 'Juan Pérez', 'condicion_pago' => 'CONTADO', 'activo' => true]);
        $this->efectivo = MetodoPago::create(['nombre' => 'EFECTIVO', 'requiere_referencia' => false, 'activo' => true]);

        foreach (['COTIZACION_VENTA' => 'CV01', 'PEDIDO' => 'PD01', 'FACTURA' => 'F001', 'BOLETA' => 'B001', 'NOTA_VENTA' => 'NV01', 'NOTA_CREDITO' => 'FC01', 'COBRO' => 'CB01', 'LIQUIDACION_COMISION' => 'LQ01'] as $tipo => $serie) {
            Serie::create(['tipo_documento' => $tipo, 'serie' => $serie, 'correlativo' => 0, 'activo' => true]);
        }
    }

    /** Ingresa stock de un lote al almacén con su costo (unidad mínima). */
    protected function stock(string $numero, int $diasVence, float $unidades, float $costo, string $estado = 'LIBERADO'): Lote
    {
        $lote = Lote::create(['producto_id' => $this->producto->id, 'numero_lote' => $numero, 'fecha_vencimiento' => now()->addDays($diasVence)->toDateString(), 'estado' => $estado]);
        DB::transaction(fn () => app(MovimientoInventario::class)->entrada($this->almacen->id, $lote, 'INVENTARIO_INICIAL', $lote, $numero, $unidades, $costo, $this->usuario->id));

        return $lote;
    }

    protected function stockLote(Lote $lote): StockLote
    {
        return StockLote::query()->where('almacen_id', $this->almacen->id)->where('lote_id', $lote->id)->firstOrFail();
    }

    /** Datos de una cotización o pedido con una línea de cajas. */
    protected function documento(array $extra = [], float $cajas = 2, float $precio = 118, float $descuento = 0): array
    {
        return [
            'fecha' => now()->toDateString(),
            'cliente_id' => $this->empresa->id,
            'vendedor_id' => $this->vendedor->id,
            'almacen_id' => $this->almacen->id,
            'lista_precio_id' => $this->lista->id,
            'moneda_id' => $this->soles->id,
            'condicion_pago' => 'CONTADO',
            'items' => [[
                'producto_id' => $this->producto->id,
                'producto_presentacion_id' => $this->caja->id,
                'cantidad' => $cajas,
                'precio_unitario' => $precio,
                'descuento' => $descuento,
            ]],
            ...$extra,
        ];
    }

    protected function crearPedido(float $cajas = 5, array $extra = []): PedidoVenta
    {
        $this->post(route('ventas.pedidos.store'), $this->documento($extra, $cajas))->assertSessionHasNoErrors();

        return PedidoVenta::query()->pedidos()->latest('id')->firstOrFail();
    }

    protected function aprobar(PedidoVenta $pedido): TestResponse
    {
        return $this->post(route('ventas.pedidos.aprobar', $pedido));
    }

    /** Emite un comprobante facturando líneas de un pedido: [pedido_detalle_id => cantidad]. */
    protected function facturarPedido(PedidoVenta $pedido, array $cantidades, string $tipo = 'FACTURA'): TestResponse
    {
        return $this->post(route('ventas.comprobantes.store'), [
            'tipo_comprobante' => $tipo,
            'pedido_id' => $pedido->id,
            'fecha_emision' => now()->toDateString(),
            'items' => collect($cantidades)->map(fn ($c, $id) => ['pedido_detalle_id' => $id, 'cantidad' => $c])->values()->all(),
        ]);
    }

    /** Venta directa de cajas. */
    protected function venderDirecto(float $cajas, array $extra = [], float $precio = 118): TestResponse
    {
        return $this->post(route('ventas.comprobantes.store'), [
            'tipo_comprobante' => 'BOLETA',
            'fecha_emision' => now()->toDateString(),
            'cliente_id' => $this->persona->id,
            'almacen_id' => $this->almacen->id,
            'moneda_id' => $this->soles->id,
            'condicion_pago' => 'CONTADO',
            'items' => [[
                'producto_id' => $this->producto->id,
                'producto_presentacion_id' => $this->caja->id,
                'cantidad' => $cajas,
                'precio_unitario' => $precio,
            ]],
            ...$extra,
        ]);
    }
}
