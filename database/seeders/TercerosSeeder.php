<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Proveedores (con contactos y productos que ofrecen) y clientes (con direcciones de entrega).
 * Cantidades: 30 proveedores y 240 clientes × SEED_ESCALA. Cada cliente queda asignado a un vendedor,
 * y por tanto a la sucursal de ese vendedor.
 */
class TercerosSeeder extends Seeder
{
    use SeederHelpers;

    public const RUC_CLIENTES_VARIOS = '00000000';

    private const TIPOS_CLIENTE = [
        // tipo => [peso, lista de precio, prefijos de razón social]
        'FARMACIA' => [35, 'Farmacias y boticas', ['Farmacia', 'Farmacia Santa', 'Farmacia San']],
        'BOTICA' => [30, 'Farmacias y boticas', ['Botica', 'Botica Santa', 'Boticas']],
        'CLINICA' => [10, 'Clínicas y hospitales', ['Clínica', 'Policlínico', 'Centro Médico']],
        'HOSPITAL' => [3, 'Clínicas y hospitales', ['Hospital Privado']],
        'DISTRIBUIDOR' => [7, 'Mayorista', ['Distribuidora', 'Droguería']],
        'PUBLICO' => [15, 'Público', []],
    ];

    public function run(): void
    {
        $ts = $this->ts();
        $f = $this->faker();
        $monedas = DB::table('monedas')->pluck('id', 'codigo')->all();

        // ---------- Proveedores ----------
        $proveedores = [];
        $totalProveedores = max(6, $this->n(30));
        for ($i = 0; $i < $totalProveedores; $i++) {
            $nombre = $this->elegir(['Droguería', 'Distribuidora', 'Importadora', 'Representaciones', 'Corporación']).' '
                .$f->lastName().' '.$this->elegir(['S.A.C.', 'S.A.', 'E.I.R.L.', 'S.R.L.']);
            $proveedores[] = DB::table('proveedores')->insertGetId([
                'tipo_documento' => 'RUC',
                'numero_documento' => $f->unique()->numerify('20#########'),
                'razon_social' => mb_strtoupper($nombre),
                'nombre_comercial' => $nombre,
                'direccion' => $f->streetAddress().', Lima',
                'telefono' => $f->numerify('(01) ###-####'),
                'email' => 'ventas'.($i + 1).'@proveedor.test',
                'moneda_id' => $this->chance(0.15) ? $monedas['USD'] : $monedas['PEN'],
                'dias_credito' => $this->elegir([0, 15, 30, 30, 45, 60]),
                'activo' => true,
            ] + $ts);
        }

        $contactos = [];
        foreach ($proveedores as $i => $proveedorId) {
            $cantidad = mt_rand(1, 3);
            for ($c = 0; $c < $cantidad; $c++) {
                $contactos[] = [
                    'proveedor_id' => $proveedorId,
                    'nombre' => $f->name(),
                    'cargo' => $this->elegir(['Ejecutivo de ventas', 'Jefe comercial', 'Asistente de ventas']),
                    'telefono' => $f->numerify('9########'),
                    'email' => 'contacto'.($c + 1).'.prov'.($i + 1).'@proveedor.test',
                    'principal' => $c === 0,
                ] + $ts;
            }
        }
        $this->insertarMasivo('proveedor_contactos', $contactos);

        // Cada producto lo ofrecen 2 a 4 proveedores; ultimo_precio = precio sin IGV de la presentación de compra
        $presentacionesCompra = DB::table('producto_presentaciones')->where('es_compra', true)->pluck('precio_venta', 'producto_id');
        $ofertas = [];
        foreach ($presentacionesCompra as $productoId => $precioVenta) {
            $elegidos = $this->elegirVarios($proveedores, mt_rand(2, 4));
            foreach ($elegidos as $k => $proveedorId) {
                $ofertas[] = [
                    'proveedor_id' => $proveedorId,
                    'producto_id' => $productoId,
                    'codigo_proveedor' => strtoupper($f->bothify('??-####')),
                    'ultimo_precio' => round($precioVenta / 1.18 * 0.70 * $this->aleatorio(0.92, 1.08), 4),
                    'fecha_ultimo_precio' => now()->subMonths($this->meses())->toDateString(),
                    'preferido' => $k === 0,
                ] + $ts;
            }
        }
        $this->insertarMasivo('proveedor_productos', $ofertas);

        // ---------- Clientes ----------
        $listas = DB::table('listas_precio')->pluck('id', 'nombre')->all();
        $vendedores = DB::table('vendedores')
            ->join('users', 'users.id', '=', 'vendedores.user_id')
            ->join('almacenes', 'almacenes.id', '=', 'users.almacen_defecto_id')
            ->get(['vendedores.id', 'almacenes.ubigeo', 'almacenes.nombre as sucursal'])
            ->all();

        DB::table('clientes')->insert([
            'tipo_documento' => 'DNI',
            'numero_documento' => self::RUC_CLIENTES_VARIOS,
            'razon_social' => 'CLIENTES VARIOS',
            'tipo_cliente' => 'PUBLICO',
            'lista_precio_id' => $listas['Público'],
            'condicion_pago' => 'CONTADO',
            'activo' => true,
        ] + $ts);

        $pesos = array_map(fn ($t) => $t[0], self::TIPOS_CLIENTE);
        $direcciones = [];
        $totalClientes = $this->n(240);
        for ($i = 0; $i < $totalClientes; $i++) {
            $tipo = $this->elegirPonderado($pesos);
            [, $lista, $prefijos] = self::TIPOS_CLIENTE[$tipo];
            $vendedor = $this->elegir($vendedores);
            $esPersona = $tipo === 'PUBLICO';
            $credito = ! $esPersona && $this->chance(0.6);

            $razonSocial = $esPersona
                ? mb_strtoupper($f->lastName().' '.$f->lastName().' '.$f->firstName())
                : mb_strtoupper($this->elegir($prefijos).' '.$f->lastName().' '.$this->elegir(['S.A.C.', 'E.I.R.L.', 'S.R.L.']));

            $direccion = $f->streetAddress();
            $clienteId = DB::table('clientes')->insertGetId([
                'tipo_documento' => $esPersona ? 'DNI' : 'RUC',
                'numero_documento' => $esPersona ? $f->unique()->numerify('4#######') : $f->unique()->numerify('20#########'),
                'razon_social' => $razonSocial,
                'tipo_cliente' => $tipo,
                'autorizacion_digemid' => $esPersona ? null : 'R.D. '.$f->numerify('####-20##'),
                'direccion_fiscal' => $direccion,
                'ubigeo' => $vendedor->ubigeo,
                'telefono' => $f->numerify('9########'),
                'email' => $esPersona ? null : 'cliente'.($i + 1).'@cliente.test',
                'lista_precio_id' => $listas[$lista],
                'vendedor_id' => $vendedor->id,
                'condicion_pago' => $credito ? 'CREDITO' : 'CONTADO',
                'limite_credito' => $credito ? $this->elegir([5000, 10000, 20000, 30000, 50000]) : 0,
                'dias_credito' => $credito ? $this->elegir([15, 30, 30, 45, 60]) : 0,
                'bloqueado' => false,
                'activo' => true,
            ] + $ts);

            if (! $esPersona) {
                $direcciones[] = ['cliente_id' => $clienteId, 'nombre' => 'Local principal', 'direccion' => $direccion, 'ubigeo' => $vendedor->ubigeo, 'contacto' => $f->name(), 'telefono' => $f->numerify('9########'), 'principal' => true] + $ts;
                if ($this->chance(0.3)) {
                    $direcciones[] = ['cliente_id' => $clienteId, 'nombre' => 'Local '.$f->lastName(), 'direccion' => $f->streetAddress(), 'ubigeo' => $vendedor->ubigeo, 'contacto' => $f->name(), 'telefono' => $f->numerify('9########'), 'principal' => false] + $ts;
                }
            }
        }
        $this->insertarMasivo('cliente_direcciones', $direcciones);
    }

    /** @param array<string,int> $pesos */
    private function elegirPonderado(array $pesos): string
    {
        $r = mt_rand(1, array_sum($pesos));
        foreach ($pesos as $clave => $peso) {
            if (($r -= $peso) <= 0) {
                return $clave;
            }
        }

        return array_key_first($pesos);
    }
}
