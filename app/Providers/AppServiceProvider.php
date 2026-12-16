<?php

namespace App\Providers;

use App\Contracts\EmisorElectronico;
use App\Models\Compras\Compra;
use App\Models\Inventario\AjusteInventario;
use App\Models\Inventario\Recepcion;
use App\Models\Inventario\Transferencia;
use App\Models\Ventas\Venta;
use App\Services\Ventas\Emisores\EmisorSinEnvio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Facturación electrónica: sin envío a SUNAT hasta integrar un proveedor
        $this->app->bind(EmisorElectronico::class, EmisorSinEnvio::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureMorphMap();
    }

    /**
     * Alias estables para relaciones polimórficas (kardex.documento_type).
     */
    protected function configureMorphMap(): void
    {
        Relation::morphMap([
            'compra' => Compra::class,
            'recepcion' => Recepcion::class,
            'venta' => Venta::class,
            'transferencia' => Transferencia::class,
            'ajuste_inventario' => AjusteInventario::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
