<?php

namespace Tests\Feature\Maestros;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccesosTest extends TestCase
{
    use RefreshDatabase;

    public function test_colaborador_empieza_sin_accesos_y_no_puede_autorizarse(): void
    {
        $u = User::factory()->create()->fresh();
        $this->assertSame('colaborador', $u->rol);
        $this->actingAs($u)->get('/dashboard')->assertInertia(fn ($p) => $p->component('InicioColaborador')->has('accesos', 0)->where('pendientes', null)->missing('compras')->missing('almacen')->missing('ventas'));
        foreach (['/terceros/clientes', '/almacen/productos', '/compras/comprobantes', '/configuracion/empresa', '/configuracion/accesos', '/compras/requerimientos/productos', '/almacen/lotes/con-stock'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->putJson('/configuracion/accesos/'.$u->id, ['rol' => 'administrador', 'permisos' => [], 'version' => $u->versionAcceso()])->assertForbidden();
        $this->assertSame('colaborador', $u->fresh()->rol);
        $this->artisan('zenix:administrador', ['correo' => $u->email])->assertExitCode(0);
        $this->actingAs($u->fresh())->get('/configuracion/accesos')->assertOk();
    }

    public function test_asignacion_revocacion_y_control_de_edicion_simultanea(): void
    {
        $admin = User::factory()->administrador()->create();
        $u = User::factory()->create()->fresh();
        $url = '/configuracion/accesos/'.$u->id;
        $datos = ['rol' => 'colaborador', 'version' => $u->versionAcceso(), 'permisos' => ['terceros.proveedores.crear', 'almacen.transferencias.crear', 'compras.cuentas_pagar.ver']];
        $this->actingAs($admin)->putJson('/configuracion/accesos/'.$admin->id, $datos)->assertForbidden();
        $this->putJson($url, ['permisos' => ['configuracion.accesos.editar']] + $datos)->assertUnprocessable();
        $this->put($url, $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->putJson($url, $datos)->assertUnprocessable();
        $this->actingAs($u->fresh())->get('/terceros/proveedores')->assertOk();
        $this->postJson('/terceros/proveedores', [])->assertUnprocessable();
        $this->getJson('/terceros/proveedores?exportar=csv')->assertForbidden();
        $this->putJson('/terceros/proveedores/10', [])->assertForbidden();
        $this->postJson('/almacen/transferencias', ['despachar' => true])->assertForbidden();
        $this->postJson('/almacen/ajustes/1/aprobar')->assertForbidden();
        $this->postJson('/compras/cuentas-por-pagar/pagos')->assertForbidden();
        $this->postJson('/compras/cuentas-por-pagar/1/pagos')->assertForbidden();
        $this->actingAs($admin)->put($url, ['version' => $u->fresh()->versionAcceso(), 'permisos' => []] + $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($u->fresh())->get('/terceros/proveedores')->assertForbidden();
    }

    public function test_accesos_de_lectura_tienen_destino_y_no_conceden_exportacion(): void
    {
        $permisos = collect(config('maestros'))->keys()->map(fn ($clave) => $clave.'.ver')->all();
        $u = User::factory()->create(['permisos' => $permisos])->fresh();
        $this->actingAs($u)->get('/dashboard')->assertInertia(fn ($p) => $p
            ->has('accesos', count($permisos))
            ->where('accesos.0.url', '/compras/requerimientos'));
        $this->withSession(['filtros.terceros_clientes_index' => ['exportar' => 'csv']])
            ->get('/terceros/clientes')->assertForbidden();
        $this->postJson('/compras/pagos/1/anular')->assertForbidden();
        $this->getJson('/configuracion/accesos')->assertForbidden();
    }

    public function test_ventas_exige_la_accion_de_cada_ruta_y_sus_auxiliares(): void
    {
        $sin = User::factory()->create()->fresh();
        $this->actingAs($sin);
        foreach (['/ventas/cotizaciones', '/ventas/pedidos', '/ventas/comprobantes', '/ventas/notas-credito', '/ventas/cuentas-por-cobrar', '/ventas/comisiones', '/ventas/reglas-comision', '/ventas/selector/clientes', '/ventas/selector/productos', '/ventas/selector/pedidos', '/ventas/selector/comprobantes'] as $url) {
            $this->getJson($url)->assertForbidden();
        }

        $u = User::factory()->create(['permisos' => ['ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.comprobantes.ver']])->fresh();
        $this->actingAs($u);
        $this->get('/ventas/cotizaciones')->assertOk();
        $this->getJson('/ventas/selector/clientes')->assertOk();
        $this->getJson('/ventas/selector/productos')->assertOk();
        $this->getJson('/ventas/selector/pedidos')->assertForbidden();
        $this->getJson('/ventas/selector/comprobantes')->assertForbidden();
        $this->postJson('/ventas/cotizaciones/1/enviar')->assertForbidden();
        $this->postJson('/ventas/cotizaciones/1/aceptar')->assertForbidden();
        $this->postJson('/ventas/cotizaciones/1/convertir')->assertForbidden();
        $this->postJson('/ventas/cotizaciones/1/anular')->assertForbidden();
        $this->getJson('/ventas/cotizaciones?exportar=csv')->assertForbidden();
        $this->postJson('/ventas/comprobantes')->assertForbidden();
        $this->postJson('/ventas/cobros/1/anular')->assertForbidden();
        $this->getJson('/ventas/liquidaciones/1')->assertForbidden();
        $this->postJson('/ventas/pedidos/1/aprobar')->assertForbidden();

        $cobrador = User::factory()->create(['permisos' => ['ventas.cuentas_cobrar.ver', 'ventas.comisiones.ver']])->fresh();
        $this->actingAs($cobrador);
        $this->get('/ventas/cuentas-por-cobrar')->assertOk();
        $this->postJson('/ventas/cuentas-por-cobrar/cobros')->assertForbidden();
        $this->postJson('/ventas/cobros/1/anular')->assertForbidden();
        $this->postJson('/ventas/comisiones/liquidar')->assertForbidden();
        $this->postJson('/ventas/liquidaciones/1/aprobar')->assertForbidden();
        $this->deleteJson('/ventas/liquidaciones/1')->assertForbidden();
    }

    public function test_promocion_y_baja_no_conservan_permisos_administrativos(): void
    {
        $admin = User::factory()->administrador()->create();
        $u = User::factory()->create()->fresh();
        $url = '/configuracion/accesos/'.$u->id;
        $this->actingAs($admin)->put($url, ['rol' => 'administrador', 'permisos' => [], 'version' => $u->versionAcceso()])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($u->fresh())->get('/configuracion/accesos')->assertOk();
        $this->actingAs($admin)->put($url, ['rol' => 'colaborador', 'permisos' => [], 'version' => $u->fresh()->versionAcceso()])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($u->fresh())->get('/configuracion/accesos')->assertForbidden();
        $admin->update(['activo' => false]);
        $this->actingAs($admin)->get('/dashboard')->assertForbidden();
    }
}
