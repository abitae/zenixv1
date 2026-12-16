<?php

namespace App\Models\Configuracion;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Datos de la empresa (tabla de una sola fila, id = 1).
 * Usar Empresa::actual() para leerla: queda en caché y se invalida al guardar.
 */
#[Table('empresa')]
#[Fillable([
    'ruc', 'razon_social', 'nombre_comercial', 'direccion_fiscal', 'ubigeo', 'departamento', 'provincia', 'distrito',
    'telefono', 'celular', 'email', 'web', 'logo', 'logo_ticket', 'isotipo', 'color_primario',
    'representante_legal', 'dni_representante', 'autorizacion_digemid', 'director_tecnico', 'colegiatura_director',
    'moneda_id', 'igv_porcentaje', 'metodo_costeo', 'dias_alerta_vencimiento', 'decimales_precio',
    'permitir_stock_negativo', 'permitir_vender_bajo_costo', 'pie_comprobante', 'cuentas_bancarias', 'zona_horaria',
])]
class Empresa extends Model
{
    public const CACHE_KEY = 'empresa';

    protected function casts(): array
    {
        return [
            'igv_porcentaje' => 'decimal:2',
            'dias_alerta_vencimiento' => 'integer',
            'decimales_precio' => 'integer',
            'permitir_stock_negativo' => 'boolean',
            'permitir_vender_bajo_costo' => 'boolean',
            'cuentas_bancarias' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * La caché guarda solo arrays: con 'serializable_classes' => false no se pueden deserializar modelos.
     * Se memoriza también por petición para no reconstruir el modelo en cada llamada.
     */
    public static function actual(): ?self
    {
        return once(function () {
            $leer = fn () => Cache::rememberForever(self::CACHE_KEY, function () {
                $empresa = static::query()->with('moneda')->find(1);

                return $empresa ? ['empresa' => $empresa->getAttributes(), 'moneda' => $empresa->moneda?->getAttributes()] : false;
            });

            $datos = $leer();
            if ($datos !== false && ! is_array($datos)) {
                // Entrada antigua guardada como objeto: se descarta y se vuelve a generar
                Cache::forget(self::CACHE_KEY);
                $datos = $leer();
            }

            if (! is_array($datos)) {
                return null;
            }

            $empresa = (new static)->newFromBuilder($datos['empresa']);
            $empresa->setRelation('moneda', $datos['moneda'] ? (new Moneda)->newFromBuilder($datos['moneda']) : null);

            return $empresa;
        });
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    /** URL pública del logo principal. */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->logo ? Storage::disk('public')->url($this->logo) : null);
    }

    protected function logoTicketUrl(): Attribute
    {
        return Attribute::get(fn () => $this->logo_ticket ? Storage::disk('public')->url($this->logo_ticket) : null);
    }

    protected function isotipoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->isotipo ? Storage::disk('public')->url($this->isotipo) : null);
    }
}
