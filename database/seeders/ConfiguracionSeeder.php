<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monedas, tipo de cambio, datos de la empresa (ficticios), parámetros y catálogos base.
 */
class ConfiguracionSeeder extends Seeder
{
    use SeederHelpers;

    public function run(): void
    {
        $ts = $this->ts();

        DB::table('monedas')->insert([
            ['codigo' => 'PEN', 'nombre' => 'Soles', 'simbolo' => 'S/', 'es_base' => true, 'activo' => true] + $ts,
            ['codigo' => 'USD', 'nombre' => 'Dólares americanos', 'simbolo' => '$', 'es_base' => false, 'activo' => true] + $ts,
        ]);
        $usd = DB::table('monedas')->where('codigo', 'USD')->value('id');
        $pen = DB::table('monedas')->where('codigo', 'PEN')->value('id');

        // Tipo de cambio diario (paseo aleatorio alrededor de 3.75)
        $filas = [];
        $venta = 3.75;
        $desde = Carbon::today()->subMonths($this->meses() + 1);
        for ($d = $desde->copy(); $d->lte(Carbon::today()); $d->addDay()) {
            $venta = round(min(3.95, max(3.55, $venta + $this->aleatorio(-0.012, 0.012))), 4);
            $filas[] = ['moneda_id' => $usd, 'fecha' => $d->toDateString(), 'compra' => round($venta - 0.008, 4), 'venta' => $venta] + $ts;
        }
        $this->insertarMasivo('tipos_cambio', $filas);

        // Empresa ficticia para pruebas
        DB::table('empresa')->insert([
            'id' => 1,
            'ruc' => '20600000001',
            'razon_social' => 'ZENIX DISTRIBUIDORA FARMACÉUTICA S.A.C.',
            'nombre_comercial' => 'Zenix Farma',
            'direccion_fiscal' => 'Av. Los Laureles 123, Cercado de Lima',
            'ubigeo' => '150101',
            'departamento' => 'Lima',
            'provincia' => 'Lima',
            'distrito' => 'Lima',
            'telefono' => '(01) 000-0000',
            'celular' => '900000000',
            'email' => 'contacto@zenix.test',
            'web' => 'https://zenix.test',
            'logo' => null,
            'logo_ticket' => null,
            'isotipo' => null,
            'color_primario' => '#0E7490',
            'representante_legal' => 'Representante de Prueba',
            'dni_representante' => '00000001',
            'autorizacion_digemid' => 'R.D. N° 0000-2026-DIGEMID',
            'director_tecnico' => 'Q.F. Director de Prueba',
            'colegiatura_director' => 'CQFP 00000',
            'moneda_id' => $pen,
            'igv_porcentaje' => 18.00,
            'metodo_costeo' => 'PROMEDIO_PONDERADO',
            'dias_alerta_vencimiento' => 90,
            'decimales_precio' => 2,
            'permitir_stock_negativo' => false,
            'permitir_vender_bajo_costo' => false,
            'pie_comprobante' => 'Representación impresa del comprobante electrónico. Datos de prueba.',
            'cuentas_bancarias' => json_encode([
                ['banco' => 'Banco de Prueba', 'moneda' => 'PEN', 'cuenta' => '000-0000000-0-00', 'cci' => '00000000000000000000'],
                ['banco' => 'Banco de Prueba', 'moneda' => 'USD', 'cuenta' => '000-0000000-1-00', 'cci' => '00000000000000000001'],
            ]),
            'zona_horaria' => 'America/Lima',
        ] + $ts);

        DB::table('configuraciones')->insert([
            ['grupo' => 'ventas', 'clave' => 'ventas.dias_validez_pedido', 'valor' => '7', 'tipo' => 'int', 'descripcion' => 'Días de validez de un pedido o cotización de venta'] + $ts,
            ['grupo' => 'ventas', 'clave' => 'ventas.permitir_credito_bloqueado', 'valor' => '0', 'tipo' => 'bool', 'descripcion' => 'Permitir vender a crédito a clientes bloqueados'] + $ts,
            ['grupo' => 'compras', 'clave' => 'compras.dias_limite_cotizacion', 'valor' => '3', 'tipo' => 'int', 'descripcion' => 'Plazo por defecto para que el proveedor responda'] + $ts,
            ['grupo' => 'inventario', 'clave' => 'inventario.dias_cuarentena', 'valor' => '2', 'tipo' => 'int', 'descripcion' => 'Días de cuarentena al recibir un lote'] + $ts,
            ['grupo' => 'impresion', 'clave' => 'impresion.formato_defecto', 'valor' => 'A4', 'tipo' => 'string', 'descripcion' => 'A4 o TICKET'] + $ts,
            ['grupo' => 'correo', 'clave' => 'correo.remitente', 'valor' => 'no-responder@zenix.test', 'tipo' => 'string', 'descripcion' => 'Remitente de solicitudes de cotización'] + $ts,
        ]);

        DB::table('metodos_pago')->insert(array_map(fn ($m) => [
            'nombre' => $m[0], 'requiere_referencia' => $m[1], 'activo' => true,
        ] + $ts, [['EFECTIVO', false], ['TRANSFERENCIA', true], ['DEPOSITO', true], ['YAPE', true], ['PLIN', true], ['TARJETA', true], ['CHEQUE', true]]));

        DB::table('unidades_medida')->insert(array_map(fn ($u) => [
            'codigo' => $u[0], 'nombre' => $u[1],
        ] + $ts, [
            ['NIU', 'Unidad'], ['BLI', 'Blíster'], ['BX', 'Caja'], ['FRA', 'Frasco'],
            ['AMP', 'Ampolla'], ['TUB', 'Tubo'], ['SOB', 'Sobre'], ['VIA', 'Vial'],
        ]));

        DB::table('formas_farmaceuticas')->insert(array_map(fn ($f) => ['nombre' => $f] + $ts, [
            'Tableta', 'Cápsula', 'Jarabe', 'Suspensión', 'Inyectable', 'Vial', 'Crema', 'Gotas',
            'Sobre', 'Inhalador', 'Óvulo', 'Solución', 'Material médico',
        ]));
    }
}
