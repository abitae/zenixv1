<?php

namespace Tests\Feature\Almacen;

use App\Models\Configuracion\Moneda;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Kardex;
use App\Models\Inventario\Lote;
use App\Models\Productos\Producto;
use App\Models\Productos\ProductoPresentacion;
use App\Models\Productos\UnidadMedida;
use App\Models\Terceros\Proveedor;
use App\Models\User;
use App\Services\Pdf\GeneradorPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventarioTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private Moneda $soles;

    private Almacen $principal;

    private Almacen $sucursal;

    private Proveedor $proveedor;

    private Producto $producto;

    private ProductoPresentacion $unidad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->usuario = User::factory()->administrador()->create();
        $this->soles = Moneda::create(['codigo' => 'PEN', 'nombre' => 'Soles', 'simbolo' => 'S/', 'es_base' => true]);
        $this->principal = Almacen::create(['codigo' => 'ALM01', 'nombre' => 'Principal', 'es_principal' => true]);
        $this->sucursal = Almacen::create(['codigo' => 'ALM02', 'nombre' => 'Sucursal']);
        $this->proveedor = Proveedor::create(['numero_documento' => '20100000001', 'razon_social' => 'Droguería Sur', 'moneda_id' => $this->soles->id]);
        $um = UnidadMedida::create(['codigo' => 'NIU', 'nombre' => 'Unidad']);
        $this->producto = Producto::create(['codigo' => 'P001', 'nombre' => 'Amoxicilina 500mg', 'unidad_minima_id' => $um->id, 'stock_minimo' => 50, 'stock_maximo' => 200]);
        $this->unidad = ProductoPresentacion::create(['producto_id' => $this->producto->id, 'unidad_medida_id' => $um->id, 'nombre' => 'Unidad', 'factor' => 1, 'es_compra' => true]);
    }

    /** Compra directa (sin orden) que deja stock en el almacén indicado. */
    private function comprar(Almacen $almacen, float $cantidad, float $precio, string $lote, string $vence, string $numero): void
    {
        $this->post(route('compras.comprobantes.store'), [
            'tipo_comprobante' => 'NOTA_VENTA',
            'serie' => 'N001',
            'numero' => $numero,
            'proveedor_id' => $this->proveedor->id,
            'almacen_id' => $almacen->id,
            'fecha_emision' => now()->toDateString(),
            'moneda_id' => $this->soles->id,
            'tipo_cambio' => 1,
            'items' => [[
                'producto_id' => $this->producto->id,
                'producto_presentacion_id' => $this->unidad->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
                'numero_lote' => $lote,
                'fecha_vencimiento' => $vence,
            ]],
        ])->assertSessionHasNoErrors();
    }

    public function test_stock_por_producto_con_niveles_por_almacen_y_lotes_fefo(): void
    {
        $this->actingAs($this->usuario);
        $this->comprar($this->principal, 300, 2, 'B', now()->addYear()->toDateString(), '1');
        $this->comprar($this->sucursal, 20, 1, 'A', now()->addMonths(2)->toDateString(), '2');

        // Total 320 (sobre el máximo en el principal, bajo el mínimo en la sucursal): una sola vista de productos
        $this->get(route('almacen.productos.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('almacen/productos/Index')
                ->where('registros.data.0.stock', fn ($v) => (float) $v === 320.0)
                ->where('registros.data.0.almacenes_bajo_minimo', 1)
                ->where('registros.data.0.almacenes_sobre_maximo', 1)
                ->where('registros.data.0.presentaciones.0.nombre', 'Unidad')
                ->where('conteo.bajo_minimo', 1)
                ->where('conteo.sobre_maximo', 1)
                ->where('valorizado', fn ($v) => (float) $v === 620.0));

        $this->get(route('almacen.productos.index', ['almacen_id' => $this->principal->id, 'stock' => 'bajo_minimo']))
            ->assertInertia(fn ($page) => $page->where('registros.total', 0)->where('conteo.sobre_maximo', 1));
        $this->get(route('almacen.productos.index', ['stock' => 'sin_stock']))
            ->assertInertia(fn ($page) => $page->where('registros.total', 0));

        // La dirección antigua de stock redirige conservando los filtros
        $this->get(route('almacen.stock.index', ['estado' => 'bajo_minimo', 'almacen_id' => $this->sucursal->id]))
            ->assertStatus(301)
            ->assertRedirect(route('almacen.productos.index', ['almacen_id' => $this->sucursal->id, 'stock' => 'bajo_minimo']));

        // Lotes con stock (FEFO) y solo los que se pueden mover
        $this->getJson(route('almacen.lotes.con-stock', ['producto_id' => $this->producto->id]))
            ->assertOk()
            ->assertJsonPath('0.numero_lote', 'A')
            ->assertJsonPath('1.numero_lote', 'B')
            ->assertJsonPath('1.cantidad', 300);
        Lote::query()->where('numero_lote', 'A')->update(['estado' => 'CUARENTENA']);
        $this->getJson(route('almacen.lotes.con-stock', ['producto_id' => $this->producto->id, 'disponibles' => 1]))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.numero_lote', 'B');
        $this->get(route('almacen.productos.index'))
            ->assertInertia(fn ($page) => $page
                ->where('registros.data.0.stock', fn ($v) => (float) $v === 320.0)
                ->where('registros.data.0.disponible', fn ($v) => (float) $v === 300.0));
        $this->get(route('almacen.productos.show', $this->producto->id))
            ->assertInertia(fn ($page) => $page->where('almacenes.1.disponible', 0));
        Lote::query()->where('numero_lote', 'A')->update(['estado' => 'LIBERADO']);

        // Ficha del producto: stock por almacén con su nivel, lotes FEFO y últimos movimientos
        $this->get(route('almacen.productos.show', $this->producto->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('almacen/productos/Detalle')
                ->where('producto.codigo', 'P001')
                ->where('almacenes.0.cantidad', fn ($v) => (float) $v === 300.0)
                ->where('almacenes.0.nivel', 'sobre_maximo')
                ->where('almacenes.1.nivel', 'bajo_minimo')
                ->where('lotes.0.numero_lote', 'A')
                ->has('movimientos', 2)
                ->where('movimientos.0.documento_url', fn ($u) => str_contains((string) $u, '/compras/comprobantes/')));

        // Requerimientos: sin sucursal, sugiere lo que está bajo el mínimo en algún almacén
        $this->getJson(route('compras.requerimientos.productos', ['bajo_stock' => 1]))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.codigo', 'P001');
        $this->getJson(route('compras.requerimientos.productos', ['bajo_stock' => 1, 'almacen_id' => $this->principal->id]))
            ->assertOk()->assertJsonCount(0);

        // Bandeja y sidebar: bajo el mínimo en algún almacén
        $this->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('almacen.bajo_minimo', 1)
                ->where('almacen.lotes_por_vencer', 1)
                ->where('pendientes.bajo_minimo', 1));

        $csv = $this->get(route('almacen.productos.index', ['exportar' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Amoxicilina 500mg', $csv);
    }

    public function test_kardex_con_saldo_inicial_enlaces_csv_y_pdf(): void
    {
        $this->actingAs($this->usuario);
        $this->get(route('almacen.kardex.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('producto', null)->where('registros.total', 0));

        $this->comprar($this->principal, 100, 2, 'L1', now()->addYear()->toDateString(), '1');
        Kardex::query()->update(['fecha' => now()->subDays(40)]);
        $this->comprar($this->principal, 50, 3, 'L1', now()->addYear()->toDateString(), '2');

        $this->get(route('almacen.kardex.index', ['producto_id' => $this->producto->id, 'almacen_id' => $this->principal->id]))
            ->assertInertia(fn ($page) => $page
                ->component('almacen/kardex/Index')
                ->where('producto.codigo', 'P001')
                ->where('registros.total', 1)
                ->where('inicial.saldo_cantidad', '100.000')
                ->where('totales.entradas', 50)
                ->where('registros.data.0.saldo_cantidad', '150.000')
                ->where('registros.data.0.documento_url', fn ($url) => str_contains($url, '/compras/comprobantes/')));

        $csv = $this->get(route('almacen.kardex.index', ['producto_id' => $this->producto->id, 'desde' => '', 'hasta' => '', 'exportar' => 'csv']))
            ->assertOk()->streamedContent();
        $this->assertCount(3, array_filter(explode("\n", $csv)));

        $this->get(route('almacen.kardex.index', ['producto_id' => $this->producto->id, 'exportar' => 'pdf']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_estado_de_lotes_y_vencimiento_automatico(): void
    {
        $this->actingAs($this->usuario);
        $this->comprar($this->principal, 10, 1, 'VIGENTE', now()->addYear()->toDateString(), '1');
        $this->comprar($this->principal, 10, 1, 'VIEJO', now()->addDays(5)->toDateString(), '2');
        $vigente = Lote::query()->where('numero_lote', 'VIGENTE')->sole();
        $viejo = Lote::query()->where('numero_lote', 'VIEJO')->sole();

        // La cuarentena exige motivo y deja constancia de quién la puso
        $this->post(route('almacen.lotes.estado', $vigente), ['estado' => 'CUARENTENA'])->assertSessionHasErrors('motivo');
        $this->post(route('almacen.lotes.estado', $vigente), ['estado' => 'CUARENTENA', 'motivo' => 'Análisis de calidad'])->assertSessionHasNoErrors();
        $vigente->refresh();
        $this->assertSame('CUARENTENA', $vigente->estado);
        $this->assertSame($this->usuario->id, $vigente->estado_actualizado_por);
        $this->post(route('almacen.lotes.estado', $vigente), ['estado' => 'LIBERADO'])->assertSessionHasNoErrors();
        $this->assertSame('LIBERADO', $vigente->fresh()->estado);

        // Un lote ya vencido se marca solo y no se puede liberar
        $viejo->update(['fecha_vencimiento' => now()->subDay()->toDateString()]);
        $this->artisan('inventario:marcar-vencidos')->assertSuccessful();
        $this->assertSame('VENCIDO', $viejo->fresh()->estado);
        $this->assertSame('LIBERADO', $vigente->fresh()->estado);
        $this->post(route('almacen.lotes.estado', $viejo), ['estado' => 'LIBERADO'])->assertSessionHasErrors('estado');

        $this->get(route('almacen.lotes.index', ['estado' => 'vencidos']))
            ->assertInertia(fn ($page) => $page
                ->component('almacen/lotes/Index')
                ->where('registros.total', 1)
                ->where('registros.data.0.numero_lote', 'VIEJO')
                ->where('conteo.con_stock', 2));
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('pendientes.lotes_vencidos', 1));
    }

    public function test_kardex_no_genera_pdf_truncado_y_conserva_csv_completo(): void
    {
        $this->actingAs($this->usuario);
        $this->comprar($this->principal, 1, 2, 'L1', now()->addYear()->toDateString(), '1');
        $fila = Kardex::query()->sole()->getAttributes();
        unset($fila['id']);
        foreach (array_chunk(array_fill(0, 1998, $fila), 30) as $bloque) {
            Kardex::query()->insert($bloque);
        }
        $url = route('almacen.kardex.index', ['producto_id' => $this->producto->id]);
        $pdf = $this->partialMock(GeneradorPdf::class);
        foreach ([1999, 2000] as $total) {
            $pdf->shouldReceive('generar')->once()->withArgs(fn ($vista, $datos) => $datos['movimientos']->count() === $total && (int) $datos['totales']->entradas === $total
            )->andReturn('PDF');
            $this->get($url.'&exportar=pdf')->assertOk();
            Kardex::query()->insert($fila);
        }
        $this->getJson($url.'&exportar=pdf')->assertStatus(422);
        $csv = $this->get($url.'&exportar=csv')->assertOk()->streamedContent();
        $this->assertSame(2001, substr_count($csv, 'L1'));
    }
}
