<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Usuarios de prueba y vendedores.
 *
 * Todos los usuarios usan la contraseña de prueba "password".
 *   admin@open9.dev (administrador), gerente@zenix.test, compras@zenix.test → acceso a las 4 sucursales
 *   almacen{N}@zenix.test, caja{N}@zenix.test                    → solo la sucursal N (1..4)
 *   vendedor{N}{M}@zenix.test                                     → vendedor M de la sucursal N
 */
class UsuarioSeeder extends Seeder
{
    use SeederHelpers;

    public const ADMINISTRADOR = 'admin@open9.dev';

    public const VENDEDORES_POR_SUCURSAL = 3;

    public function run(): void
    {
        $ts = $this->ts();
        $password = Hash::make('password');
        $almacenes = DB::table('almacenes')->orderBy('codigo')->pluck('id')->all();

        $crear = function (string $nombre, string $email, ?int $almacenId) use ($ts, $password): int {
            return DB::table('users')->insertGetId([
                'name' => $nombre,
                'email' => $email,
                'rol' => $email === self::ADMINISTRADOR ? 'administrador' : 'colaborador',
                'email_verified_at' => now(),
                'password' => $password,
                'remember_token' => Str::random(10),
                'activo' => true,
                'almacen_defecto_id' => $almacenId,
            ] + $ts);
        };

        $pivot = [];
        foreach ([['Administrador', self::ADMINISTRADOR], ['Gerente General', 'gerente@zenix.test'], ['Jefe de Compras', 'compras@zenix.test']] as [$nombre, $email]) {
            $id = $crear($nombre, $email, $almacenes[0]);
            foreach ($almacenes as $almacenId) {
                $pivot[] = ['user_id' => $id, 'almacen_id' => $almacenId];
            }
        }

        $vendedores = [];
        $bases = ['VENTA_NETA', 'VENTA_NETA', 'COBRADO', 'UTILIDAD'];
        foreach ($almacenes as $i => $almacenId) {
            $n = $i + 1;

            $almacenero = $crear($this->faker()->name().' (Almacén)', "almacen{$n}@zenix.test", $almacenId);
            DB::table('almacenes')->where('id', $almacenId)->update(['responsable_id' => $almacenero]);
            $pivot[] = ['user_id' => $almacenero, 'almacen_id' => $almacenId];

            $cajero = $crear($this->faker()->name().' (Caja)', "caja{$n}@zenix.test", $almacenId);
            $pivot[] = ['user_id' => $cajero, 'almacen_id' => $almacenId];

            for ($m = 1; $m <= self::VENDEDORES_POR_SUCURSAL; $m++) {
                $nombre = $this->faker()->firstName().' '.$this->faker()->lastName();
                $userId = $crear($nombre, "vendedor{$n}{$m}@zenix.test", $almacenId);
                $pivot[] = ['user_id' => $userId, 'almacen_id' => $almacenId];

                $base = $this->elegir($bases);
                $vendedores[] = [
                    'user_id' => $userId,
                    'codigo' => sprintf('V%02d%02d', $n, $m),
                    'nombres' => $nombre,
                    'numero_documento' => $this->faker()->unique()->numerify('4#######'),
                    'telefono' => $this->faker()->numerify('9########'),
                    'comision_porcentaje' => $base === 'UTILIDAD' ? $this->elegir([8, 10, 12]) : $this->elegir([1.5, 2, 2.5, 3]),
                    'base_comision' => $base,
                    'meta_mensual' => $this->elegir([30000, 40000, 50000, 60000]) * $this->escala(),
                    'activo' => true,
                ] + $ts;
            }
        }

        DB::table('almacen_user')->insert($pivot);
        DB::table('vendedores')->insert($vendedores);
    }
}
