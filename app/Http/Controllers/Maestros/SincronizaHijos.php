<?php

namespace App\Http\Controllers\Maestros;

use App\Models\Terceros\Cliente;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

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
        $campo = $relacion->getParent() instanceof Cliente ? 'direcciones' : 'contactos';
        if (collect($filas)->where('principal', true)->count() > 1) {
            throw ValidationException::withMessages([$campo => 'Solo puede haber una fila principal.']);
        }
        $existentes = (clone $relacion)->lockForUpdate()->get()->keyBy('id');
        foreach ($filas as $i => $fila) {
            $hijo = isset($fila['id']) ? $existentes->get($fila['id']) : $relacion->make();
            if (! $hijo) {
                throw ValidationException::withMessages(["$campo.$i.id" => 'La fila no pertenece a esta ficha o ya se eliminó.']);
            }
            $fila['principal'] ??= false;
            $hijo->fill(Arr::only($fila, $campos));
            $relacion->save($hijo);
            $conservar[] = $hijo->getKey();
        }

        (clone $relacion)->whereKeyNot($conservar)->delete();
    }
}
