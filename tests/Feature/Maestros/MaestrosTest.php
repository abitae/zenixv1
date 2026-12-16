<?php

namespace Tests\Feature\Maestros;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use App\Models\Terceros\Cliente;
use App\Models\Terceros\Proveedor;
use App\Models\Terceros\Vendedor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaestrosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->administrador()->create());
    }

    public function test_moneda_y_sucursal_predeterminadas_activas(): void
    {
        foreach ([['monedas', Moneda::class, 'es_base', ['codigo' => 'PEN', 'nombre' => 'Sol', 'simbolo' => 'S/'], 'USD'], ['sucursales', Almacen::class, 'es_principal', ['codigo' => 'A', 'nombre' => 'Centro'], 'B']] as [$ruta,$modelo,$campo,$datos,$codigo]) {
            $url = '/configuracion/'.$ruta;
            $this->post($url, $datos)->assertRedirect()->assertSessionHasNoErrors();
            $r = $modelo::sole();
            $this->assertTrue($r->{$campo});
            $this->putJson("$url/$r->id", [$campo => false] + $datos)->assertUnprocessable();
            $this->putJson("$url/$r->id", ['activo' => false] + $datos)->assertUnprocessable();
            $this->delete("$url/$r->id")->assertRedirect();
            $this->assertNotNull($r->fresh());
            $this->post($url, ['codigo' => $codigo, $campo => true] + $datos)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($codigo, $modelo::where($campo, true)->sole()->codigo);
        }
    }

    public function test_nota_ingreso_y_proteccion_correlativos(): void
    {
        $s = Serie::where('tipo_documento', 'NOTA_INGRESO')->sole();
        $url = '/configuracion/series/'.$s->id;
        $datos = ['serie' => $s->serie, 'tipo_documento' => $s->tipo_documento, 'correlativo' => 10];
        $this->put($url, $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(10, $s->fresh()->correlativo);
        $this->putJson($url, ['correlativo' => 1] + $datos)->assertJsonValidationErrors('correlativo');
        $this->putJson($url, ['activo' => false] + $datos)->assertJsonValidationErrors('activo');
        $this->putJson($url, ['serie' => 'OTRA'] + $datos)->assertJsonValidationErrors('serie');
        $this->delete($url)->assertRedirect();
        $this->assertNotNull($s->fresh());
    }

    public function test_cuentas_bancarias_se_vacian_solo_con_instruccion_explicita(): void
    {
        $datos = ['ruc' => '20100000001', 'razon_social' => 'Prueba', 'igv_porcentaje' => 18, 'metodo_costeo' => 'PROMEDIO_PONDERADO', 'dias_alerta_vencimiento' => 30, 'decimales_precio' => 2, 'zona_horaria' => 'America/Lima'];
        Moneda::create(['codigo' => 'PEN', 'nombre' => 'Sol', 'simbolo' => 'S/', 'es_base' => true]);
        $this->post('/configuracion/empresa', $datos + ['cuentas_bancarias' => [['banco' => 'Prueba', 'moneda' => 'PEN', 'cuenta' => '123']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/configuracion/empresa', $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(1, Empresa::sole()->cuentas_bancarias);
        $this->post('/configuracion/empresa', $datos + ['reemplazar_cuentas' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([], Empresa::sole()->cuentas_bancarias);
    }

    public function test_contactos_y_direcciones_omitidos_duplicados_y_ajenos(): void
    {
        foreach ([['clientes', Cliente::class, 'direcciones', ['direccion' => 'A']], ['proveedores', Proveedor::class, 'contactos', []]] as [$ruta,$modelo,$campo,$extra]) {
            $datos = ['razon_social' => 'Uno', 'tipo_documento' => 'RUC', 'numero_documento' => '20100000001', 'dias_credito' => 0, 'condicion_pago' => 'CONTADO', 'tipo_cliente' => 'PUBLICO', 'limite_credito' => 0];
            $a = $modelo::create(['razon_social' => 'Uno', 'numero_documento' => '20100000001']);
            $b = $modelo::create(['razon_social' => 'Dos', 'numero_documento' => '20100000002']);
            $fila = ['nombre' => 'Principal', 'principal' => true] + $extra;
            $propio = $a->{$campo}()->create($fila);
            $ajeno = $b->{$campo}()->create($fila);
            $url = "/terceros/$ruta/$a->id";
            $this->put($url, $datos)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertEquals(1, $a->{$campo}()->count());
            $version = $this->getJson($url.'/ficha?editar=1')->assertOk()->json('version');
            $this->putJson($url, $datos + [$campo => [$fila, $fila]])->assertUnprocessable();
            $this->putJson($url, $datos + [$campo => [['id' => $ajeno->id] + $fila]])->assertUnprocessable();
            $this->putJson($url, $datos + [$campo => [['id' => $propio->id] + $fila, ['id' => $propio->id, 'principal' => false] + $fila]])->assertUnprocessable();
            $propio->update(['nombre' => 'Modificado']);
            $this->putJson($url, $datos + [$campo => [], 'version' => $version])->assertJsonValidationErrors('version');
            $this->put($url, $datos + [$campo => []])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertEquals(0, $a->{$campo}()->count());
            $this->assertEquals(1, $b->{$campo}()->count());
        }
    }

    public function test_saldos_y_metas_no_mezclan_divisas(): void
    {
        $proveedor = Proveedor::create(['razon_social' => 'Proveedor', 'numero_documento' => '20100000001']);
        $cliente = Cliente::create(['razon_social' => 'Cliente', 'numero_documento' => '20100000002']);
        $vendedor = Vendedor::create(['nombres' => 'Vendedor', 'codigo' => 'V1']);
        $almacen = Almacen::create(['nombre' => 'Central', 'codigo' => 'A']);
        $serie = Serie::create(['tipo_documento' => 'FACTURA', 'serie' => 'F001']);
        foreach (['PEN' => 100, 'USD' => 50] as $codigo => $monto) {
            $moneda = Moneda::create(['codigo' => $codigo, 'nombre' => $codigo, 'simbolo' => $codigo]);
            $datos = ['serie' => 'F001', 'numero' => $moneda->id, 'tipo_comprobante' => 'FACTURA', 'fecha_emision' => now(), 'almacen_id' => $almacen->id, 'moneda_id' => $moneda->id, 'saldo' => $monto, 'total' => $monto];
            DB::table('compras')->insert($datos + ['proveedor_id' => $proveedor->id]);
            DB::table('ventas')->insert($datos + ['cliente_id' => $cliente->id, 'serie_id' => $serie->id, 'vendedor_id' => $vendedor->id]);
        }
        foreach (['clientes', 'proveedores', 'vendedores'] as $t) {
            $rel = $t === 'proveedores' ? 'compras' : 'ventas';
            $campo = $t === 'vendedores' ? 'ventas_mes' : 'deuda';
            $this->get('/terceros/'.$t)->assertOk()->assertInertia(fn ($p) => $p->where("registros.data.0.$campo", fn ($v) => (float) $v === 100.0)->has("registros.data.0.$rel", 2)->where("registros.data.0.$rel.1.moneda.codigo", 'USD'));
            $csv = $this->get('/terceros/'.$t.'?exportar=csv')->assertOk()->streamedContent();
            $this->assertStringContainsString('PEN 100.00 | USD 50.00', $csv);
            $this->getJson('/terceros/'.$t.'/1/ficha')->assertOk()->assertJsonCount(2, 'documentos');
        }
        $this->assertEquals(100, $cliente->deudaPendiente());
        $this->assertEquals(50, $cliente->deudaPendiente('USD'));
    }

    public function test_reglas_de_clientes_vendedores_y_metodos(): void
    {
        $this->postJson('/terceros/clientes', ['tipo_cliente' => 'BOTICA'])->assertJsonValidationErrors('autorizacion_digemid');
        $usuario = User::factory()->create();
        Vendedor::create(['codigo' => 'V1', 'nombres' => 'Uno', 'user_id' => $usuario->id]);
        $this->postJson('/terceros/vendedores', ['user_id' => $usuario->id, 'comision_porcentaje' => 101])->assertJsonValidationErrors(['user_id', 'comision_porcentaje']);
        $this->post('/configuracion/metodos-pago', ['nombre' => 'TRANSFERENCIA', 'requiere_referencia' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('metodos_pago', ['nombre' => 'TRANSFERENCIA', 'requiere_referencia' => 1]);
    }
}
