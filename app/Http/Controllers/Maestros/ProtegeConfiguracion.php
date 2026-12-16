<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Models\Configuracion\Serie;
use App\Models\Inventario\Almacen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

trait ProtegeConfiguracion
{
    /** Serializa las altas, sustituciones y bajas en los catálogos con invariantes globales. */
    private function bloquearConfiguracion(): void
    {
        if (in_array($this->modelo, [Moneda::class, Almacen::class, Serie::class], true)) {
            $this->modelo::query()->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    private function comprobarBaja(Model $registro): void
    {
        if (($registro instanceof Moneda && $registro->es_base) || ($registro instanceof Almacen && $registro->es_principal)) {
            throw ValidationException::withMessages(['activo' => 'Primero elija otro registro activo como predeterminado.']);
        }
        if ($registro instanceof Serie) {
            $this->comprobarSerie($registro, []);
        }
    }

    protected function guardarPredeterminado(Moneda|Almacen $registro, array $datos, string $campo): Model
    {
        $anterior = $registro->exists && $registro->{$campo};
        $registro->fill($datos);
        $activo = $registro->activo ?? true;
        if ($anterior && ! $registro->{$campo}) {
            throw ValidationException::withMessages([$campo => 'Seleccione primero otra opción predeterminada.']);
        }
        if ($registro->{$campo} && ! $activo) {
            throw ValidationException::withMessages(['activo' => 'El registro predeterminado debe permanecer activo.']);
        }
        if ($activo && ! $registro->{$campo} && ! $registro->newQuery()->where($campo, true)->where('activo', true)->exists()) {
            $registro->{$campo} = true;
        }
        $registro->save();
        if ($registro->{$campo}) {
            $registro->newQuery()->whereKeyNot($registro->id)->where($campo, true)->update([$campo => false]);
            if ($registro instanceof Moneda) {
                Empresa::query()->whereKey(1)->update(['moneda_id' => $registro->id]);
                DB::afterCommit(fn () => Cache::forget(Empresa::CACHE_KEY));
            }
        }

        return $registro;
    }

    protected function comprobarSerie(Serie $serie, array $datos): void
    {
        if (! $serie->exists) {
            return;
        }
        $cambiaIdentidad = ! $datos || $datos['tipo_documento'] !== $serie->tipo_documento
            || $datos['serie'] !== $serie->serie || (int) ($datos['almacen_id'] ?? 0) !== (int) $serie->almacen_id;
        if ($cambiaIdentidad && $serie->correlativo > 0) {
            throw ValidationException::withMessages(['serie' => 'La serie ya tiene numeración. Conserve sus datos y cree otra serie si necesita reemplazarla.']);
        }
        if ($datos && $datos['correlativo'] < $serie->correlativo) {
            throw ValidationException::withMessages(['correlativo' => "El último correlativo ya es {$serie->correlativo}. Actualice la ficha."]);
        }
        if (! $serie->activo || (! $cambiaIdentidad && ($datos['activo'] ?? true))) {
            return;
        }
        $alternativa = Serie::query()->whereKeyNot($serie->id)->where('tipo_documento', $serie->tipo_documento)
            ->where('activo', true)->where(fn ($q) => $q->whereNull('almacen_id')->orWhere('almacen_id', $serie->almacen_id));
        if (! $alternativa->exists()) {
            throw ValidationException::withMessages(['activo' => 'Es la última serie activa para este documento y ámbito. Active una sustituta antes de continuar.']);
        }
    }

    private function auditar(Model $registro, string $accion): void
    {
        if (! request()->is('configuracion/*')) {
            return;
        }
        Log::info('Configuración modificada', [
            'usuario' => request()->user()?->id, 'tabla' => $registro->getTable(),
            'registro' => $registro->getKey(), 'accion' => $accion,
            'campos' => array_keys($registro->getChanges()),
        ]);
    }
}
