<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 4 sucursales (cada una con su almacén) y sus series de documentos.
 * SUC01 es el almacén principal: recibe la mayoría de compras y abastece a las demás por transferencia.
 */
class SucursalSeeder extends Seeder
{
    use SeederHelpers;

    public const SUCURSALES = [
        ['SUC01', 'Sucursal Lima Centro', 'Av. Los Laureles 123, Cercado de Lima', '150101', '0000', true],
        ['SUC02', 'Sucursal Arequipa', 'Calle Los Olivos 456, Cercado', '040101', '0001', false],
        ['SUC03', 'Sucursal Trujillo', 'Av. Las Palmeras 789, Trujillo', '130101', '0002', false],
        ['SUC04', 'Sucursal Chiclayo', 'Jr. Los Cedros 321, Chiclayo', '140101', '0003', false],
    ];

    /** Series por sucursal: tipo => prefijo (se completa con el n° de sucursal). */
    private const SERIES_SUCURSAL = [
        'FACTURA' => ['F00', true],
        'BOLETA' => ['B00', true],
        'NOTA_CREDITO' => ['FC0', true],
        'NOTA_VENTA' => ['NV0', false],
        'COTIZACION_VENTA' => ['CV0', false],
        'PEDIDO' => ['PD0', false],
        'COBRO' => ['CB0', false],
        'TRANSFERENCIA' => ['TR0', false],
        'AJUSTE' => ['AJ0', false],
    ];

    /** Series globales (almacen_id null). */
    private const SERIES_GLOBALES = [
        'ORDEN_COMPRA' => 'OC01',
        'SOLICITUD_COTIZACION' => 'SC01',
        'PAGO' => 'PG01',
        'LIQUIDACION_COMISION' => 'LQ01',
    ];

    public function run(): void
    {
        $ts = $this->ts();
        $series = [];

        foreach (self::SUCURSALES as $i => [$codigo, $nombre, $direccion, $ubigeo, $establecimiento, $principal]) {
            $almacenId = DB::table('almacenes')->insertGetId([
                'codigo' => $codigo,
                'nombre' => $nombre,
                'direccion' => $direccion,
                'ubigeo' => $ubigeo,
                'codigo_establecimiento' => $establecimiento,
                'es_principal' => $principal,
                'permite_venta' => true,
                'activo' => true,
            ] + $ts);

            foreach (self::SERIES_SUCURSAL as $tipo => [$prefijo, $electronico]) {
                $series[] = [
                    'almacen_id' => $almacenId,
                    'tipo_documento' => $tipo,
                    'serie' => $prefijo.($i + 1),
                    'correlativo' => 0,
                    'es_electronico' => $electronico,
                    'activo' => true,
                ] + $ts;
            }
        }

        foreach (self::SERIES_GLOBALES as $tipo => $serie) {
            $series[] = ['almacen_id' => null, 'tipo_documento' => $tipo, 'serie' => $serie, 'correlativo' => 0, 'es_electronico' => false, 'activo' => true] + $ts;
        }

        DB::table('series')->insert($series);
    }
}
