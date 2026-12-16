<?php

use App\Models\User;
use App\Services\Ventas\CotizacionVentaService;
use App\Services\Ventas\PedidoVentaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Inventario: los lotes vencidos dejan de estar disponibles
Schedule::command('inventario:marcar-vencidos')->dailyAt('00:10');

// Ventas: cotizaciones enviadas y pedidos aprobados sin facturar vencen al pasar su validez (los pedidos liberan su reserva)
Artisan::command('ventas:vencer-documentos', function (CotizacionVentaService $cotizaciones, PedidoVentaService $pedidos) {
    $this->info('Cotizaciones vencidas: '.$cotizaciones->vencerPendientes());
    $this->info('Pedidos vencidos: '.$pedidos->vencerPendientes());
})->purpose('Vence cotizaciones y pedidos de venta cuya validez ya pasó');
Schedule::command('ventas:vencer-documentos')->dailyAt('00:20');

Artisan::command('zenix:administrador {correo}', function () {
    $usuario = User::query()->where('email', trim($this->argument('correo')))
        ->where('activo', true)->whereNotNull('email_verified_at')->first();
    if (! $usuario) {
        $this->error('No se encontró una cuenta activa y verificada con ese correo.');

        return 1;
    }
    $usuario->rol = 'administrador';
    $usuario->permisos = [];
    $usuario->save();
    Log::info('Administrador designado desde consola', ['usuario' => $usuario->id]);
    $this->info('Administrador designado.');

    return 0;
})->purpose('Designar explícitamente un administrador por correo verificado');
