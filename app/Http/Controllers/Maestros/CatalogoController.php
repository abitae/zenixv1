<?php

namespace App\Http\Controllers\Maestros;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Base para los mantenimientos de tablas maestras: listado con búsqueda, filtros, orden y paginación,
 * y alta/edición/eliminación con mensajes flash.
 *
 * Parámetros de listado: q (texto), sort, dir (asc|desc), per_page, estado (activos|inactivos).
 */
abstract class CatalogoController extends Controller
{
    use ProtegeConfiguracion;

    /** @var class-string<Model> */
    protected string $modelo;

    /** Página Inertia. */
    protected string $vista;

    /** Nombre singular para los mensajes ("Laboratorio"). */
    protected string $etiqueta = 'Registro';

    /** Columnas donde busca el texto "q". */
    protected array $buscables = ['nombre'];

    /** Columnas por las que se puede ordenar. */
    protected array $ordenables = ['nombre'];

    protected string $ordenDefecto = 'nombre';

    /** El modelo tiene columna "activo" (habilita el filtro por estado). */
    protected bool $tieneActivo = true;

    /** @return array<string, mixed> */
    abstract protected function reglas(Request $request, ?Model $registro): array;

    /** Nombres legibles de los campos para los mensajes de validación. */
    protected function atributos(): array
    {
        return [];
    }

    protected function consulta(Request $request): Builder
    {
        return $this->modelo::query();
    }

    /** Filtros propios del módulo (además de q y estado). */
    protected function filtrar(Builder $query, Request $request): void
    {
        //
    }

    /** Props extra para la vista (opciones de selects, etc.). */
    protected function props(Request $request): array
    {
        return [];
    }

    /** Claves de filtros propios que se devuelven a la vista. */
    protected array $filtrosExtra = [];

    public function index(Request $request): Response|StreamedResponse
    {
        $query = $this->consulta($request);

        if ($texto = trim((string) $request->input('q'))) {
            $query->where(function (Builder $q) use ($texto) {
                foreach ($this->buscables as $columna) {
                    $q->orWhere($columna, 'like', "%{$texto}%");
                }
            });
        }

        if ($this->tieneActivo && in_array($request->input('estado'), ['activos', 'inactivos'], true)) {
            $query->where($query->getModel()->qualifyColumn('activo'), $request->input('estado') === 'activos');
        }

        $this->filtrar($query, $request);

        $sort = in_array($request->input('sort'), $this->ordenables, true) ? $request->input('sort') : $this->ordenDefecto;
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->input('per_page'), [10, 20, 50, 100], true) ? (int) $request->input('per_page') : 20;

        $query->orderBy($sort, $dir)->orderBy('id');
        if ($this instanceof TerceroController && $request->input('exportar') === 'csv') {
            return $this->exportacion($query);
        }

        return Inertia::render($this->vista, [
            'registros' => $query->paginate($perPage)->withQueryString(),
            'filtros' => [
                'q' => $request->input('q', ''),
                'estado' => $request->input('estado', ''),
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage,
                ...collect($this->filtrosExtra)->mapWithKeys(fn ($k) => [$k => $request->input($k, '')])->all(),
            ],
            ...$this->props($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate($this->reglas($request, null), [], $this->atributos());

        $registro = DB::transaction(function () use ($datos, $request) {
            $this->bloquearConfiguracion();

            return $this->guardar(new $this->modelo, $datos, $request);
        }, 3);
        $this->auditar($registro, 'alta');

        return $this->ok("{$this->etiqueta} registrado correctamente.");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $registro = $this->modelo::query()->findOrFail($id);
        $datos = $request->validate($this->reglas($request, $registro), [], $this->atributos());

        $registro = DB::transaction(function () use ($id, $datos, $request) {
            $this->bloquearConfiguracion();
            $registro = $this->modelo::query()->lockForUpdate()->findOrFail($id);
            if ($this instanceof TerceroController) {
                $this->comprobarVersion($registro, $request);
            }

            return $this->guardar($registro, $datos, $request);
        }, 3);
        $this->auditar($registro, 'edición');

        return $this->ok("{$this->etiqueta} actualizado correctamente.");
    }

    public function destroy(int $id): RedirectResponse
    {
        try {
            $registro = DB::transaction(function () use ($id) {
                $this->bloquearConfiguracion();
                $registro = $this->modelo::query()->lockForUpdate()->findOrFail($id);
                $this->comprobarBaja($registro);
                $registro->delete();

                return $registro;
            }, 3);
            $this->auditar($registro, 'eliminación');
        } catch (ValidationException $e) {
            return $this->error($e->getMessage());
        } catch (QueryException) {
            $sugerencia = $this->tieneActivo ? ' Puedes desactivarlo.' : '';

            return $this->error("No se puede eliminar «{$this->etiqueta}»: tiene registros relacionados.{$sugerencia}");
        }

        return $this->ok("{$this->etiqueta} eliminado.");
    }

    protected function guardar(Model $registro, array $datos, Request $request): Model
    {
        $registro->fill($datos)->save();

        return $registro;
    }

    protected function ok(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    protected function error(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

        return back();
    }
}
