<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Models\Compras\OrdenCompra;
use App\Models\Cotizaciones\SolicitudCotizacion;
use App\Services\Compras\OrdenCompraService;
use App\Services\Pdf\GeneradorPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Órdenes de compra: generación desde un requerimiento adjudicado e impresión.
 */
class OrdenCompraController extends Controller
{
    /** Genera una orden de compra por cada proveedor ganador del requerimiento. */
    public function generar(Request $request, SolicitudCotizacion $requerimiento, OrdenCompraService $servicio): RedirectResponse
    {
        $datos = $request->validate([
            'fecha' => ['required', 'date'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ], [], ['observacion' => 'observación']);

        $ordenes = $servicio->generarDesdeRequerimiento($requerimiento, $request->user(), $datos['fecha'], $datos['observacion'] ?? null);

        $cantidad = $ordenes->count();
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $cantidad === 1
                ? "Se generó la orden de compra {$ordenes->first()->numero}."
                : "Se generaron {$cantidad} órdenes de compra: {$ordenes->first()->numero} a {$ordenes->last()->numero}.",
        ]);

        return to_route('compras.requerimientos.show', [$requerimiento, 'pestana' => 'ordenes']);
    }

    /** PDF de la orden de compra (vista previa; ?descargar=1 para descargar). */
    public function pdf(Request $request, OrdenCompra $orden, GeneradorPdf $pdf): Response
    {
        $orden->load([
            'proveedor:id,numero_documento,razon_social,direccion,telefono,email',
            'almacen:id,codigo,nombre,direccion',
            'moneda:id,codigo,nombre,simbolo',
            'usuario:id,name',
            'aprobador:id,name',
            'solicitudCotizacion:id,numero',
            'detalles' => fn ($q) => $q->orderBy('id'),
            'detalles.producto:id,codigo,nombre,laboratorio_id',
            'detalles.producto.laboratorio:id,nombre',
            'detalles.presentacion:id,nombre,factor',
        ]);

        $contenido = $pdf->generar('pdf.orden-compra', ['oc' => $orden], "Orden de compra {$orden->numero}");

        return $pdf->respuesta($contenido, $orden->numero, $request->boolean('descargar'));
    }
}
