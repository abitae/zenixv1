<?php

namespace Tests\Feature\Compras;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ListadosComprasTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_las_ordenes_de_compra(): void
    {
        $this->withoutVite()->actingAs(User::factory()->administrador()->create())
            ->get(route('compras.ordenes_compra.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('compras/ordenes/Index')
                ->has('registros.data')
                ->has('conteo'));
    }

    public function test_lista_las_cuentas_por_pagar(): void
    {
        $this->withoutVite()->actingAs(User::factory()->administrador()->create())
            ->get(route('compras.cuentas_pagar.index', ['estado' => 'vencidas', 'q' => 'F001']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('compras/cuentas-pagar/Index')
                ->where('filtros.estado', 'vencidas')
                ->has('resumen')
                ->has('conteo'));
    }

    public function test_lista_las_cotizaciones_recibidas(): void
    {
        $this->withoutVite()->actingAs(User::factory()->administrador()->create())
            ->get(route('compras.cotizaciones.index', ['estado' => 'GANADORA', 'q' => 'abc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('compras/cotizaciones/Index')
                ->where('filtros.estado', 'GANADORA')
                ->has('registros.data')
                ->has('conteo'));
    }

    public function test_los_listados_de_compras_requieren_sesion(): void
    {
        $this->get(route('compras.ordenes_compra.index'))->assertRedirect(route('login'));
        $this->get(route('compras.cuentas_pagar.index'))->assertRedirect(route('login'));
    }
}
