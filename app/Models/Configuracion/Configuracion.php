<?php

namespace App\Models\Configuracion;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Parámetros del sistema clave-valor. Uso: Configuracion::valor('ventas.dias_validez_pedido', 7)
 */
#[Table('configuraciones')]
#[Fillable(['grupo', 'clave', 'valor', 'tipo', 'descripcion'])]
class Configuracion extends Model
{
    public const CACHE_KEY = 'configuraciones';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    public static function valor(string $clave, mixed $defecto = null): mixed
    {
        // Se guardan arrays: la caché no deserializa modelos ('serializable_classes' => false)
        $leer = fn () => Cache::rememberForever(self::CACHE_KEY, fn () => static::query()
            ->get(['clave', 'valor', 'tipo'])
            ->mapWithKeys(fn (self $c) => [$c->clave => $c->only(['clave', 'valor', 'tipo'])])
            ->all());

        $todas = $leer();
        if (! is_array($todas)) {
            // Entrada antigua guardada como colección de modelos: se descarta y se vuelve a generar
            Cache::forget(self::CACHE_KEY);
            $todas = $leer();
        }
        $item = $todas[$clave] ?? null;

        return $item ? (new static)->forceFill($item)->valorTipado() : $defecto;
    }

    public function valorTipado(): mixed
    {
        return match ($this->tipo) {
            'int' => (int) $this->valor,
            'bool' => filter_var($this->valor, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode((string) $this->valor, true),
            default => $this->valor,
        };
    }
}
