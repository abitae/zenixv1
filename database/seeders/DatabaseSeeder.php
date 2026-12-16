<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos de prueba masivos de Zenix con 4 sucursales.
 *
 *   php artisan migrate:fresh --seed
 *
 * Volumen configurable en .env:
 *   SEED_ESCALA=1   (0.2 = rápido para desarrollo, 3 = carga pesada)
 *   SEED_MESES=6    meses de historial hasta hoy
 *
 * Credenciales de prueba: ver UsuarioSeeder.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        mt_srand(20261215); // datos reproducibles

        $this->call([
            ConfiguracionSeeder::class,
            SucursalSeeder::class,
            UsuarioSeeder::class,
            CatalogoSeeder::class,
            TercerosSeeder::class,
            MovimientoSeeder::class,
            CotizacionProveedorSeeder::class,
            RequerimientoBorradorSeeder::class,
            TesoreriaSeeder::class,
            ComisionSeeder::class,
        ]);

        $tablas = ['productos', 'lotes', 'clientes', 'proveedores', 'compras', 'transferencias', 'ventas', 'venta_detalles', 'kardex', 'cobros', 'pagos', 'comisiones', 'solicitudes_cotizacion'];
        $this->command?->table(['Tabla', 'Registros'], array_map(fn ($t) => [$t, number_format(DB::table($t)->count())], $tablas));
    }
}
