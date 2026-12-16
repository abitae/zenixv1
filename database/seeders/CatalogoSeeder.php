<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeederHelpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Categorías, laboratorios (ficticios), productos con presentaciones y listas de precio.
 * Cantidad de productos: 300 × SEED_ESCALA.
 */
class CatalogoSeeder extends Seeder
{
    use SeederHelpers;

    private const CATEGORIAS = [
        'Medicamentos' => [
            'ANALG' => 'Analgésicos y antiinflamatorios',
            'ANTIB' => 'Antibióticos y antiinfecciosos',
            'CARDIO' => 'Cardiovasculares',
            'DIAB' => 'Antidiabéticos',
            'GASTRO' => 'Gastrointestinales',
            'RESP' => 'Respiratorios y antialérgicos',
            'SNC' => 'Sistema nervioso central',
            'VIT' => 'Vitaminas y suplementos',
            'DERMA' => 'Dermatológicos',
            'ARV' => 'Antirretrovirales',
        ],
        'Insumos médicos' => [
            'MAT' => 'Material médico descartable',
        ],
    ];

    private const LABORATORIOS = [
        ['Andes Pharma Lab', 'Perú'], ['Biofarma Pacífico', 'Perú'], ['Laboratorios Cóndor', 'Perú'],
        ['Química Amazonía', 'Perú'], ['Lab. Sol del Sur', 'Perú'], ['Farmalab Norte', 'Perú'],
        ['Vitalis Lab Demo', 'Colombia'], ['Santa Rosa Pharma', 'Perú'], ['Lab. Huascarán', 'Perú'],
        ['Genéricos Titicaca', 'Perú'], ['Pharma Lima Demo', 'Perú'], ['Biolab Misti', 'Perú'],
        ['Lab. Chavín', 'Perú'], ['Nova Salud Lab', 'Argentina'], ['Laboratorios Paracas', 'Perú'],
        ['Kuntur Farma', 'Perú'], ['Ganges Generics Demo', 'India'], ['Rhein Pharma Demo', 'Alemania'],
        ['Pampa Laboratorios', 'Argentina'], ['Insumos Médicos Demo', 'China'],
    ];

    /** forma => [unidad mínima, nombre, [[unidad, factor, nombre], ...]] */
    private const FORMAS = [
        'Tableta' => ['NIU', 'Unidad', [['BLI', 10, 'Blíster x 10'], ['BX', 100, 'Caja x 100']]],
        'Cápsula' => ['NIU', 'Unidad', [['BLI', 10, 'Blíster x 10'], ['BX', 100, 'Caja x 100']]],
        'Óvulo' => ['NIU', 'Unidad', [['BX', 6, 'Caja x 6']]],
        'Jarabe' => ['FRA', 'Frasco', [['BX', 12, 'Caja x 12 frascos']]],
        'Suspensión' => ['FRA', 'Frasco', [['BX', 12, 'Caja x 12 frascos']]],
        'Gotas' => ['FRA', 'Frasco', [['BX', 12, 'Caja x 12 frascos']]],
        'Solución' => ['FRA', 'Frasco', [['BX', 12, 'Caja x 12 frascos']]],
        'Inyectable' => ['AMP', 'Ampolla', [['BX', 10, 'Caja x 10 ampollas']]],
        'Vial' => ['VIA', 'Vial', [['BX', 5, 'Caja x 5 viales']]],
        'Crema' => ['TUB', 'Tubo', [['BX', 12, 'Caja x 12 tubos']]],
        'Sobre' => ['SOB', 'Sobre', [['BX', 50, 'Caja x 50 sobres']]],
        'Inhalador' => ['NIU', 'Unidad', [['BX', 6, 'Caja x 6']]],
        'Material médico' => ['NIU', 'Unidad', [['BX', 100, 'Caja x 100']]],
    ];

    /**
     * [nombre, concentración, forma, categoría, precio unidad mínima con IGV, condición venta, controlado, afectación IGV, almacenamiento]
     */
    private const PRINCIPIOS = [
        ['Paracetamol', '500 mg', 'Tableta', 'ANALG', 0.10],
        ['Paracetamol', '1 g', 'Tableta', 'ANALG', 0.18],
        ['Paracetamol', '120 mg/5 mL', 'Jarabe', 'ANALG', 4.50],
        ['Ibuprofeno', '400 mg', 'Tableta', 'ANALG', 0.20],
        ['Ibuprofeno', '600 mg', 'Tableta', 'ANALG', 0.28],
        ['Ibuprofeno', '100 mg/5 mL', 'Suspensión', 'ANALG', 6.00],
        ['Naproxeno', '550 mg', 'Tableta', 'ANALG', 0.35],
        ['Diclofenaco', '50 mg', 'Tableta', 'ANALG', 0.12],
        ['Diclofenaco', '75 mg/3 mL', 'Inyectable', 'ANALG', 1.50],
        ['Diclofenaco', '1% gel', 'Crema', 'ANALG', 7.50],
        ['Metamizol', '1 g/2 mL', 'Inyectable', 'ANALG', 1.20],
        ['Ketorolaco', '10 mg', 'Tableta', 'ANALG', 0.40],
        ['Meloxicam', '15 mg', 'Tableta', 'ANALG', 0.30],
        ['Celecoxib', '200 mg', 'Cápsula', 'ANALG', 1.20, 'RECETA'],
        ['Tramadol', '50 mg', 'Cápsula', 'ANALG', 0.60, 'RECETA_RETENIDA', true],
        ['Amoxicilina', '500 mg', 'Cápsula', 'ANTIB', 0.30, 'RECETA'],
        ['Amoxicilina', '250 mg/5 mL', 'Suspensión', 'ANTIB', 7.00, 'RECETA'],
        ['Amoxicilina + Ácido clavulánico', '875/125 mg', 'Tableta', 'ANTIB', 1.80, 'RECETA'],
        ['Azitromicina', '500 mg', 'Tableta', 'ANTIB', 1.50, 'RECETA'],
        ['Ciprofloxacino', '500 mg', 'Tableta', 'ANTIB', 0.45, 'RECETA'],
        ['Cefalexina', '500 mg', 'Cápsula', 'ANTIB', 0.50, 'RECETA'],
        ['Ceftriaxona', '1 g', 'Vial', 'ANTIB', 4.50, 'RECETA'],
        ['Clindamicina', '300 mg', 'Cápsula', 'ANTIB', 1.10, 'RECETA'],
        ['Metronidazol', '500 mg', 'Tableta', 'ANTIB', 0.20, 'RECETA'],
        ['Metronidazol', '500 mg', 'Óvulo', 'ANTIB', 1.20, 'RECETA'],
        ['Nitrofurantoína', '100 mg', 'Cápsula', 'ANTIB', 0.50, 'RECETA'],
        ['Fluconazol', '150 mg', 'Cápsula', 'ANTIB', 1.50, 'RECETA'],
        ['Losartán', '50 mg', 'Tableta', 'CARDIO', 0.15, 'RECETA'],
        ['Losartán', '100 mg', 'Tableta', 'CARDIO', 0.25, 'RECETA'],
        ['Enalapril', '10 mg', 'Tableta', 'CARDIO', 0.10, 'RECETA'],
        ['Enalapril', '20 mg', 'Tableta', 'CARDIO', 0.14, 'RECETA'],
        ['Amlodipino', '5 mg', 'Tableta', 'CARDIO', 0.12, 'RECETA'],
        ['Amlodipino', '10 mg', 'Tableta', 'CARDIO', 0.18, 'RECETA'],
        ['Atorvastatina', '20 mg', 'Tableta', 'CARDIO', 0.35, 'RECETA'],
        ['Atorvastatina', '40 mg', 'Tableta', 'CARDIO', 0.50, 'RECETA'],
        ['Clopidogrel', '75 mg', 'Tableta', 'CARDIO', 0.60, 'RECETA'],
        ['Ácido acetilsalicílico', '100 mg', 'Tableta', 'CARDIO', 0.08],
        ['Carvedilol', '25 mg', 'Tableta', 'CARDIO', 0.40, 'RECETA'],
        ['Hidroclorotiazida', '25 mg', 'Tableta', 'CARDIO', 0.08, 'RECETA'],
        ['Furosemida', '40 mg', 'Tableta', 'CARDIO', 0.10, 'RECETA'],
        ['Metformina', '850 mg', 'Tableta', 'DIAB', 0.12, 'RECETA'],
        ['Metformina', '1000 mg', 'Tableta', 'DIAB', 0.16, 'RECETA'],
        ['Glibenclamida', '5 mg', 'Tableta', 'DIAB', 0.08, 'RECETA'],
        ['Sitagliptina', '100 mg', 'Tableta', 'DIAB', 2.50, 'RECETA'],
        ['Insulina humana NPH', '100 UI/mL', 'Vial', 'DIAB', 35.00, 'RECETA', false, '10', 'REFRIGERADO'],
        ['Insulina glargina', '100 UI/mL', 'Vial', 'DIAB', 85.00, 'RECETA', false, '10', 'REFRIGERADO'],
        ['Omeprazol', '20 mg', 'Cápsula', 'GASTRO', 0.15],
        ['Omeprazol', '40 mg', 'Vial', 'GASTRO', 6.00, 'RECETA'],
        ['Pantoprazol', '40 mg', 'Tableta', 'GASTRO', 0.60],
        ['Loperamida', '2 mg', 'Tableta', 'GASTRO', 0.25],
        ['Sales de rehidratación oral', '20.5 g', 'Sobre', 'GASTRO', 1.50],
        ['Domperidona', '10 mg', 'Tableta', 'GASTRO', 0.30],
        ['Simeticona', '80 mg', 'Tableta', 'GASTRO', 0.30],
        ['Butilhioscina', '10 mg', 'Tableta', 'GASTRO', 0.35],
        ['Metoclopramida', '10 mg/2 mL', 'Inyectable', 'GASTRO', 1.00, 'RECETA'],
        ['Bisacodilo', '5 mg', 'Tableta', 'GASTRO', 0.20],
        ['Loratadina', '10 mg', 'Tableta', 'RESP', 0.10],
        ['Loratadina', '5 mg/5 mL', 'Jarabe', 'RESP', 5.00],
        ['Cetirizina', '10 mg', 'Tableta', 'RESP', 0.15],
        ['Clorfenamina', '4 mg', 'Tableta', 'RESP', 0.05],
        ['Salbutamol', '100 mcg/dosis', 'Inhalador', 'RESP', 15.00, 'RECETA'],
        ['Budesonida', '200 mcg/dosis', 'Inhalador', 'RESP', 45.00, 'RECETA'],
        ['Ambroxol', '30 mg/5 mL', 'Jarabe', 'RESP', 6.50],
        ['Dextrometorfano', '15 mg/5 mL', 'Jarabe', 'RESP', 7.00],
        ['Prednisona', '5 mg', 'Tableta', 'RESP', 0.12, 'RECETA'],
        ['Prednisona', '20 mg', 'Tableta', 'RESP', 0.25, 'RECETA'],
        ['Dexametasona', '4 mg/mL', 'Inyectable', 'RESP', 1.80, 'RECETA'],
        ['Montelukast', '10 mg', 'Tableta', 'RESP', 1.20, 'RECETA'],
        ['Clonazepam', '2 mg', 'Tableta', 'SNC', 0.50, 'RECETA_RETENIDA', true],
        ['Diazepam', '10 mg', 'Tableta', 'SNC', 0.30, 'RECETA_RETENIDA', true],
        ['Alprazolam', '0.5 mg', 'Tableta', 'SNC', 0.40, 'RECETA_RETENIDA', true],
        ['Sertralina', '50 mg', 'Tableta', 'SNC', 0.60, 'RECETA'],
        ['Carbamazepina', '200 mg', 'Tableta', 'SNC', 0.25, 'RECETA'],
        ['Fenitoína', '100 mg', 'Cápsula', 'SNC', 0.25, 'RECETA'],
        ['Complejo B', '3 mL', 'Inyectable', 'VIT', 2.50],
        ['Vitamina C', '1 g', 'Tableta', 'VIT', 0.80],
        ['Sulfato ferroso', '300 mg', 'Tableta', 'VIT', 0.10],
        ['Ácido fólico', '0.5 mg', 'Tableta', 'VIT', 0.05],
        ['Calcio + Vitamina D3', '600 mg/400 UI', 'Tableta', 'VIT', 0.40],
        ['Multivitamínico', '120 mL', 'Jarabe', 'VIT', 18.00],
        ['Zinc', '20 mg', 'Tableta', 'VIT', 0.30],
        ['Clotrimazol', '1%', 'Crema', 'DERMA', 4.00],
        ['Betametasona', '0.05%', 'Crema', 'DERMA', 6.00, 'RECETA'],
        ['Mupirocina', '2%', 'Crema', 'DERMA', 15.00, 'RECETA'],
        ['Ketoconazol', '2%', 'Crema', 'DERMA', 8.00],
        ['Tenofovir + Emtricitabina', '300/200 mg', 'Tableta', 'ARV', 3.50, 'RECETA', false, '20'],
        ['Jeringa descartable', '5 mL', 'Material médico', 'MAT', 0.35],
        ['Guantes de látex', 'Talla M', 'Material médico', 'MAT', 0.25],
        ['Gasa estéril', '10 x 10 cm', 'Material médico', 'MAT', 0.50],
        ['Mascarilla quirúrgica', '3 pliegues', 'Material médico', 'MAT', 0.20],
        ['Equipo de venoclisis', 'Adulto', 'Material médico', 'MAT', 2.00],
        ['Alcohol etílico', '70° 1 L', 'Solución', 'MAT', 9.00],
    ];

    /** nombre lista => factor sobre el precio base */
    public const LISTAS_PRECIO = ['Público' => 1.00, 'Farmacias y boticas' => 0.85, 'Clínicas y hospitales' => 0.88, 'Mayorista' => 0.80];

    public function run(): void
    {
        $ts = $this->ts();
        $hoy = Carbon::today();

        // Categorías (padre → hijas)
        $categorias = [];
        foreach (self::CATEGORIAS as $padre => $hijas) {
            $padreId = DB::table('categorias')->insertGetId(['nombre' => $padre, 'activo' => true] + $ts);
            foreach ($hijas as $clave => $nombre) {
                $categorias[$clave] = DB::table('categorias')->insertGetId(['parent_id' => $padreId, 'nombre' => $nombre, 'activo' => true] + $ts);
            }
        }

        DB::table('laboratorios')->insert(array_map(fn ($l) => ['nombre' => $l[0], 'pais' => $l[1], 'activo' => true] + $ts, self::LABORATORIOS));
        $laboratorios = DB::table('laboratorios')->get(['id', 'pais'])->all();
        $insumos = DB::table('laboratorios')->where('nombre', 'Insumos Médicos Demo')->value('id');

        $unidades = DB::table('unidades_medida')->pluck('id', 'codigo')->all();
        $formas = DB::table('formas_farmaceuticas')->pluck('id', 'nombre')->all();

        // Combinaciones principio × laboratorio hasta llegar al total deseado
        $objetivo = $this->n(300);
        $combinaciones = [];
        $usadas = [];
        $filas = self::PRINCIPIOS;
        shuffle($filas);
        foreach (array_slice($filas, 0, $objetivo) as $fila) {
            $combinaciones[] = [$fila, null];
        }
        $intentos = 0;
        while (count($combinaciones) < $objetivo && $intentos++ < $objetivo * 20) {
            $fila = $this->elegir(self::PRINCIPIOS);
            $lab = $this->elegir($laboratorios);
            $clave = $fila[0].$fila[1].$fila[2].'|'.$lab->id;
            if ($fila[3] === 'MAT' || isset($usadas[$clave])) {
                continue;
            }
            $usadas[$clave] = true;
            $combinaciones[] = [$fila, $lab];
        }

        $presentaciones = [];
        foreach ($combinaciones as $i => [$fila, $lab]) {
            [$nombre, $concentracion, $forma, $categoria, $precio] = $fila;
            $condicion = $fila[5] ?? 'LIBRE';
            $controlado = $fila[6] ?? false;
            $afectacion = $fila[7] ?? '10';
            $almacenamiento = $fila[8] ?? 'AMBIENTE';

            if ($categoria === 'MAT') {
                $lab = (object) ['id' => $insumos, 'pais' => 'China'];
            }
            $lab ??= $this->elegir($laboratorios);

            [$unidadMinima, $nombreMinima, $mayores] = self::FORMAS[$forma];
            $factorMayor = end($mayores)[1];
            $stockMinimo = round($factorMayor * $this->aleatorio(0.5, 3));
            $precio = round($precio * $this->aleatorio(0.8, 1.4), 2);

            $productoId = DB::table('productos')->insertGetId([
                'codigo' => sprintf('P%05d', $i + 1),
                'codigo_digemid' => $this->faker()->numerify('#####'),
                'nombre' => trim("{$nombre} {$concentracion} ".($forma === 'Material médico' ? '' : $forma)),
                'principio_activo' => $categoria === 'MAT' ? null : $nombre,
                'concentracion' => $concentracion,
                'categoria_id' => $categorias[$categoria],
                'laboratorio_id' => $lab->id,
                'forma_farmaceutica_id' => $formas[$forma],
                'unidad_minima_id' => $unidades[$unidadMinima],
                'registro_sanitario' => ($lab->pais === 'Perú' ? 'EN-' : 'EE-').$this->faker()->numerify('0####'),
                'vencimiento_registro' => $this->chance(0.05)
                    ? $hoy->copy()->addDays(mt_rand(5, 60))->toDateString()
                    : $hoy->copy()->addMonths(mt_rand(6, 60))->toDateString(),
                'tipo_afectacion_igv' => $afectacion,
                'condicion_venta' => $condicion,
                'controlado' => $controlado,
                'condicion_almacenamiento' => $almacenamiento,
                'temperatura_min' => $almacenamiento === 'REFRIGERADO' ? 2 : 15,
                'temperatura_max' => $almacenamiento === 'REFRIGERADO' ? 8 : 30,
                'stock_minimo' => $stockMinimo,
                'stock_maximo' => $stockMinimo * 4,
                'activo' => true,
            ] + $ts);

            $presentaciones[] = [
                'producto_id' => $productoId,
                'unidad_medida_id' => $unidades[$unidadMinima],
                'nombre' => $nombreMinima,
                'factor' => 1,
                'codigo_barras' => $this->faker()->unique()->ean13(),
                'precio_venta' => $precio,
                'es_compra' => false,
                'es_venta' => false,
                'activo' => true,
            ] + $ts;

            foreach ($mayores as $j => [$unidad, $factor, $nombrePres]) {
                $esMayor = $j === array_key_last($mayores);
                $descuento = $factor >= 50 ? 0.90 : ($factor >= 10 ? 0.95 : 0.97);
                $presentaciones[] = [
                    'producto_id' => $productoId,
                    'unidad_medida_id' => $unidades[$unidad],
                    'nombre' => $nombrePres,
                    'factor' => $factor,
                    'codigo_barras' => $this->faker()->unique()->ean13(),
                    'precio_venta' => round($precio * $factor * $descuento, 2),
                    'es_compra' => $esMayor,
                    'es_venta' => $esMayor,
                    'activo' => true,
                ] + $ts;
            }
        }
        $this->insertarMasivo('producto_presentaciones', $presentaciones);

        // Listas de precio
        $pen = DB::table('monedas')->where('codigo', 'PEN')->value('id');
        $todas = DB::table('producto_presentaciones')->get(['id', 'precio_venta']);
        $detalles = [];
        foreach (self::LISTAS_PRECIO as $nombre => $factor) {
            $listaId = DB::table('listas_precio')->insertGetId([
                'nombre' => $nombre, 'moneda_id' => $pen, 'es_defecto' => $factor === 1.00, 'activo' => true,
            ] + $ts);
            foreach ($todas as $p) {
                $precio = round($p->precio_venta * $factor, 2);
                $detalles[] = [
                    'lista_precio_id' => $listaId,
                    'producto_presentacion_id' => $p->id,
                    'precio' => $precio,
                    'precio_minimo' => round($precio * 0.95, 2),
                ] + $ts;
            }
        }
        $this->insertarMasivo('lista_precio_detalles', $detalles);
    }
}
