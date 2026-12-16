<?php

namespace App\Http\Controllers\Maestros;

use App\Http\Controllers\Controller;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Datos de la empresa, logotipos y parámetros generales.
 */
class EmpresaController extends Controller
{
    private const IMAGENES = ['logo', 'logo_ticket', 'isotipo'];

    public function edit(): Response
    {
        $empresa = Empresa::query()->firstOrNew(['id' => 1]);

        return Inertia::render('maestros/configuracion/Empresa', [
            'empresa' => [
                ...$empresa->toArray(),
                'logo_url' => $empresa->logo_url,
                'logo_ticket_url' => $empresa->logo_ticket_url,
                'isotipo_url' => $empresa->isotipo_url,
            ],
            'monedas' => Moneda::query()->where('activo', true)->orderByDesc('es_base')->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'es_base']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if ($request->boolean('reemplazar_cuentas') && ! $request->has('cuentas_bancarias')) {
            $request->merge(['cuentas_bancarias' => []]);
        }
        $imagen = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'];
        $datos = $request->validate([
            'ruc' => ['required', 'digits:11'],
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre_comercial' => ['nullable', 'string', 'max:255'],
            'direccion_fiscal' => ['nullable', 'string', 'max:255'],
            'ubigeo' => ['nullable', 'digits:6'],
            'departamento' => ['nullable', 'string', 'max:100'],
            'provincia' => ['nullable', 'string', 'max:100'],
            'distrito' => ['nullable', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'celular' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'web' => ['nullable', 'url', 'max:255'],
            'color_primario' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'representante_legal' => ['nullable', 'string', 'max:255'],
            'dni_representante' => ['nullable', 'string', 'max:15'],
            'autorizacion_digemid' => ['nullable', 'string', 'max:255'],
            'director_tecnico' => ['nullable', 'string', 'max:255'],
            'colegiatura_director' => ['nullable', 'string', 'max:20'],
            'moneda_id' => ['nullable', 'integer', Rule::exists('monedas', 'id')->where('activo', true)->where('es_base', true)],
            'igv_porcentaje' => ['required', 'numeric', 'between:0,100'],
            'metodo_costeo' => ['required', Rule::in(['PROMEDIO_PONDERADO', 'FIFO'])],
            'dias_alerta_vencimiento' => ['required', 'integer', 'min:1', 'max:730'],
            'decimales_precio' => ['required', 'integer', 'between:0,6'],
            'permitir_stock_negativo' => ['boolean'],
            'permitir_vender_bajo_costo' => ['boolean'],
            'pie_comprobante' => ['nullable', 'string', 'max:2000'],
            'cuentas_bancarias' => ['nullable', 'array'],
            'cuentas_bancarias.*.banco' => ['required', 'string', 'max:100'],
            'cuentas_bancarias.*.moneda' => ['required', 'string', 'size:3', Rule::exists('monedas', 'codigo')->where('activo', true)],
            'cuentas_bancarias.*.cuenta' => ['required', 'string', 'max:30'],
            'cuentas_bancarias.*.cci' => ['nullable', 'string', 'max:30'],
            'zona_horaria' => ['required', 'timezone'],
            'logo' => $imagen,
            'logo_ticket' => $imagen,
            'isotipo' => $imagen,
            'quitar' => ['array'],
            'quitar.*' => [Rule::in(self::IMAGENES)],
        ], [], [
            'razon_social' => 'razón social',
            'direccion_fiscal' => 'dirección fiscal',
            'telefono' => 'teléfono',
            'igv_porcentaje' => '% IGV',
            'metodo_costeo' => 'método de costeo',
            'dias_alerta_vencimiento' => 'días de alerta',
            'decimales_precio' => 'decimales',
            'zona_horaria' => 'zona horaria',
            'logo_ticket' => 'logo para ticket',
            'cuentas_bancarias.*.banco' => 'banco',
            'cuentas_bancarias.*.cuenta' => 'número de cuenta',
        ]);

        $nuevos = [];
        $antiguos = [];
        try {
            foreach (self::IMAGENES as $campo) {
                if ($request->hasFile($campo)) {
                    $ruta = $request->file($campo)->store('empresa', 'public');
                    if (! $ruta) {
                        throw ValidationException::withMessages([$campo => 'No se pudo guardar la imagen.']);
                    }
                    $nuevos[$campo] = $ruta;
                }
            }
            $cambios = DB::transaction(function () use ($datos, $nuevos, &$antiguos) {
                $base = Moneda::where('activo', true)->where('es_base', true)->lockForUpdate()->first();
                if (isset($datos['moneda_id']) && (int) $datos['moneda_id'] !== $base?->id) {
                    throw ValidationException::withMessages(['moneda_id' => 'La moneda base cambió. Recargue los datos de empresa.']);
                }
                $datos['moneda_id'] = $base?->id;
                $empresa = Empresa::query()->lockForUpdate()->find(1) ?? new Empresa;
                $empresa->id = 1;
                foreach (['metodo_costeo' => 'PROMEDIO_PONDERADO', 'permitir_stock_negativo' => false, 'permitir_vender_bajo_costo' => false] as $campo => $predeterminado) {
                    if (isset($datos[$campo]) && $datos[$campo] != ($empresa->{$campo} ?? $predeterminado)) {
                        throw ValidationException::withMessages([$campo => 'Este parámetro aún no admite cambios.']);
                    }
                }
                foreach (self::IMAGENES as $campo) {
                    if (isset($nuevos[$campo]) || in_array($campo, $datos['quitar'] ?? [], true)) {
                        if ($empresa->{$campo}) {
                            $antiguos[] = $empresa->{$campo};
                        }
                        $empresa->{$campo} = $nuevos[$campo] ?? null;
                    }
                    unset($datos[$campo]);
                }
                unset($datos['quitar']);
                $empresa->fill($datos);
                $campos = array_keys($empresa->getDirty());
                $empresa->save();

                return $campos;
            });
        } catch (\Throwable $e) {
            if ($nuevos) {
                Storage::disk('public')->delete(array_values($nuevos));
            }
            throw $e;
        }
        if ($antiguos) {
            Storage::disk('public')->delete($antiguos);
        }
        Log::info('Configuración de empresa modificada', ['usuario' => $request->user()->id, 'campos' => $cambios]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos de la empresa actualizados.']);

        return back();
    }
}
