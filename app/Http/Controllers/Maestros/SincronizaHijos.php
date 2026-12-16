<?php

namespace App\Http\Controllers\Maestros;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

trait SincronizaHijos
{
    /**
     * Crea, actualiza y elimina los registros hijos para que coincidan con la lista enviada por el formulario.
     *
     * @param  list<array<string, mixed>>  $filas
     * @param  list<string>  $campos
     */
    protected function sincronizarHijos(HasMany $relacion, array $filas, array $campos): void
    {
        $conservar = [];
        foreach ($filas as $fila) {
            $hijo = isset($fila['id']) ? (clone $relacion)->findOrNew($fila['id']) : $relacion->make();
            $hijo->fill(Arr::only($fila, $campos));
            $relacion->save($hijo);
            $conservar[] = $hijo->getKey();
        }

        (clone $relacion)->whereKeyNot($conservar)->delete();
    }
}
