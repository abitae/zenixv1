<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccesoController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('maestros/configuracion/Accesos', [
            'usuarios' => User::query()->orderBy('name')->get(['id', 'name', 'email', 'activo', 'rol', 'permisos', 'email_verified_at'])
                ->map(fn (User $u) => $u->only(['id', 'name', 'email', 'activo', 'rol', 'permisos', 'email_verified_at']) + ['version' => $u->versionAcceso()]),
            'catalogo' => config('maestros'),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        abort_if($request->user()->id === $id, 403, 'No puede cambiar su propio acceso.');
        $permitidos = collect(config('maestros'))->flatMap(fn ($item, $clave) => array_map(fn ($a) => "$clave.$a", $item[1]))->all();
        $datos = $request->validate([
            'rol' => ['required', Rule::in(['administrador', 'colaborador'])],
            'permisos' => ['present', 'array', 'list'],
            'permisos.*' => ['string', 'distinct', Rule::in($permitidos)],
            'version' => ['required', 'string'],
        ]);
        $permisos = [];
        if ($datos['rol'] === 'colaborador') {
            foreach ($datos['permisos'] as $permiso) {
                $permisos[] = $permiso;
                $permisos[] = substr($permiso, 0, strrpos($permiso, '.')).'.ver';
            }
        }
        $permisos = array_values(array_unique($permisos));
        sort($permisos);
        $antes = DB::transaction(function () use ($id, $request, $datos, $permisos) {
            $usuarios = User::whereIn('id', [$request->user()->id, $id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $usuarios->get($request->user()->id);
            abort_unless($actor?->activo && $actor->esAdministrador(), 403);
            $u = $usuarios->get($id);
            abort_unless($u, 404);
            if ($datos['version'] !== $u->versionAcceso()) {
                throw ValidationException::withMessages(['version' => 'Los permisos cambiaron. Recargue antes de continuar.']);
            }
            if ($datos['rol'] === 'administrador' && (! $u->activo || ! $u->hasVerifiedEmail())) {
                throw ValidationException::withMessages(['rol' => 'Solo se puede promover una cuenta activa con correo verificado.']);
            }
            $antes = $u->only(['rol', 'permisos']);
            $u->rol = $datos['rol'];
            $u->permisos = $permisos;
            $u->save();

            return $antes;
        }, 3);
        Log::info('Permisos actualizados', ['administrador' => $request->user()->id, 'usuario' => $id, 'antes' => $antes, 'rol' => $datos['rol'], 'permisos' => $permisos]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Permisos actualizados.']);

        return back();
    }
}
