<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccesoMaestros
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        abort_unless($usuario && ($usuario->activo ?? $usuario->fresh()?->activo), 403);
        if ($usuario->esAdministrador()) {
            return $next($request);
        }
        $nombre = $request->route()->getName();
        if ($nombre === 'dashboard') {
            return $next($request);
        }
        abort_if(str_starts_with($nombre, 'configuracion.accesos.'), 403);

        // Los formularios relacionados solo comparten las consultas auxiliares necesarias.
        $auxiliares = match ($nombre) {
            'compras.requerimientos.productos' => ['compras.requerimientos.crear', 'compras.requerimientos.editar', 'compras.comprobantes.crear', 'almacen.ajustes.crear', 'almacen.transferencias.crear', 'almacen.transferencias.editar', 'almacen.kardex.ver'],
            'compras.requerimientos.proveedores_sugeridos' => ['compras.requerimientos.crear', 'compras.requerimientos.editar'],
            'compras.comprobantes.lotes' => ['compras.comprobantes.crear', 'almacen.recepciones.crear', 'almacen.ajustes.crear'],
            'compras.comprobantes.existe','compras.comprobantes.ordenes','compras.comprobantes.proveedores' => ['compras.comprobantes.crear'],
            'almacen.recepciones.ordenes' => ['almacen.recepciones.crear'],
            'ventas.selector.clientes' => ['ventas.cotizaciones.crear', 'ventas.cotizaciones.editar', 'ventas.pedidos.crear', 'ventas.pedidos.editar', 'ventas.comprobantes.crear'],
            'ventas.selector.productos' => ['ventas.cotizaciones.crear', 'ventas.cotizaciones.editar', 'ventas.pedidos.crear', 'ventas.pedidos.editar', 'ventas.comprobantes.crear', 'ventas.reglas_comision.crear', 'ventas.reglas_comision.editar'],
            'ventas.selector.pedidos' => ['ventas.comprobantes.crear'],
            'ventas.selector.comprobantes' => ['ventas.notas_credito.crear'],
            'almacen.lotes.con-stock' => ['almacen.lotes.ver', 'almacen.ajustes.crear', 'almacen.transferencias.crear', 'almacen.transferencias.editar'],
            default => null,
        };
        if ($auxiliares !== null) {
            abort_unless(collect($auxiliares)->contains(fn ($p) => $usuario->puede($p)), 403);

            return $next($request);
        }
        $nombre = str_replace(
            ['compras.requerimientos.cotizaciones.', 'compras.requerimientos.ordenes.', 'compras.pagos.', 'almacen.stock.', 'ventas.cobros.', 'ventas.liquidaciones.'],
            ['compras.cotizaciones.', 'compras.ordenes_compra.', 'compras.cuentas_pagar.', 'almacen.productos.', 'ventas.cuentas_cobrar.', 'ventas.comisiones.'],
            $nombre,
        );
        $partes = explode('.', $nombre);
        abort_unless(count($partes) === 3, 403);
        [$modulo,$pantalla,$metodo] = $partes;
        $accion = match ($metodo) {
            'index','show','ficha' => 'ver',
            'store','create' => 'crear',
            'update' => 'editar',
            'edit' => $nombre === 'configuracion.empresa.edit' ? 'ver' : 'editar',
            'destroy' => 'eliminar',
            'pdf','hoja-conteo' => 'exportar',
            // Ventas: respuesta del cliente, copia de cotización y edición de liquidaciones en borrador
            'aceptar','rechazar' => 'responder',
            'duplicar' => 'crear',
            'ajustar','descartar' => 'liquidar',
            default => $metodo,
        };
        if ($metodo === 'index' && $request->filled('exportar')) {
            $accion = 'exportar';
        }
        if ($metodo === 'ficha' && $request->boolean('editar')) {
            $accion = 'editar';
        }
        abort_unless($usuario->puede("$modulo.$pantalla.$accion"), 403);
        if ($pantalla === 'transferencias' && $request->boolean('despachar')) {
            abort_unless($usuario->puede('almacen.transferencias.despachar'), 403);
        }

        return $next($request);
    }
}
