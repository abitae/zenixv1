<?php

namespace Database\Seeders\Concerns;

use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Support\Facades\DB;

/**
 * Utilidades compartidas por los seeders de prueba.
 *
 * Volumen configurable por .env:
 *   SEED_ESCALA=1   multiplica la cantidad de productos, clientes, ventas, etc. (0.2 = rápido, 3 = carga pesada)
 *   SEED_MESES=6    meses de historial de movimientos hasta hoy
 */
trait SeederHelpers
{
    private static ?Generator $fakerInstance = null;

    /** @var array<int, int> correlativo en memoria por serie_id */
    private array $correlativos = [];

    /** @var array<string, object> */
    private array $seriesCache = [];

    protected function faker(): Generator
    {
        return self::$fakerInstance ??= FakerFactory::create('es_PE');
    }

    protected function escala(): float
    {
        return max(0.05, (float) env('SEED_ESCALA', 1));
    }

    protected function n(int|float $base): int
    {
        return max(1, (int) round($base * $this->escala()));
    }

    protected function meses(): int
    {
        return max(1, (int) env('SEED_MESES', 6));
    }

    protected function insertarMasivo(string $tabla, array $filas, int $porLote = 500): void
    {
        foreach (array_chunk($filas, $porLote) as $lote) {
            DB::table($tabla)->insert($lote);
        }
    }

    /** Serie por tipo de documento y almacén (null = serie global). */
    protected function serie(string $tipo, ?int $almacenId = null): object
    {
        $clave = $tipo.'|'.($almacenId ?? 0);

        return $this->seriesCache[$clave] ??= DB::table('series')
            ->where('tipo_documento', $tipo)
            ->when($almacenId, fn ($q) => $q->where('almacen_id', $almacenId), fn ($q) => $q->whereNull('almacen_id'))
            ->firstOrFail();
    }

    protected function siguienteNumero(object $serie): int
    {
        $this->correlativos[$serie->id] ??= (int) $serie->correlativo;

        return ++$this->correlativos[$serie->id];
    }

    /** @return array{0:int,1:string} [numero, "SERIE-000001"] */
    protected function numerar(object $serie): array
    {
        $numero = $this->siguienteNumero($serie);

        return [$numero, $serie->serie.'-'.str_pad((string) $numero, 6, '0', STR_PAD_LEFT)];
    }

    protected function guardarCorrelativos(): void
    {
        foreach ($this->correlativos as $serieId => $correlativo) {
            DB::table('series')->where('id', $serieId)->update(['correlativo' => $correlativo]);
        }
    }

    protected function chance(float $probabilidad): bool
    {
        return mt_rand() / mt_getrandmax() < $probabilidad;
    }

    protected function aleatorio(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }

    protected function poisson(float $lambda): int
    {
        $l = exp(-$lambda);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= mt_rand() / mt_getrandmax();
        } while ($p > $l);

        return $k - 1;
    }

    /** @template T @param array<T> $items @return T */
    protected function elegir(array $items): mixed
    {
        return $items[array_rand($items)];
    }

    /** @return array<int, mixed> */
    protected function elegirVarios(array $items, int $cantidad): array
    {
        $cantidad = min($cantidad, count($items));
        if ($cantidad <= 0) {
            return [];
        }
        $claves = (array) array_rand($items, $cantidad);

        return array_map(fn ($k) => $items[$k], $claves);
    }

    protected function ts(?string $fecha = null): array
    {
        $fecha ??= now()->toDateTimeString();

        return ['created_at' => $fecha, 'updated_at' => $fecha];
    }
}
