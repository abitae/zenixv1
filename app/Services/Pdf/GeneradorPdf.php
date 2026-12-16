<?php

namespace App\Services\Pdf;

use App\Models\Configuracion\Empresa;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * Genera documentos PDF con mPDF a partir de vistas Blade (resources/views/pdf).
 * Todas las vistas reciben $empresa y $logo (ruta local del logo, o null).
 */
class GeneradorPdf
{
    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $opciones  Opciones de mPDF (format, orientation, márgenes…)
     */
    public function generar(string $vista, array $datos, string $titulo, array $opciones = []): string
    {
        $temporal = storage_path('app/mpdf');
        File::ensureDirectoryExists($temporal);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'default_font' => 'dejavusanscondensed',
            'default_font_size' => 8.5,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 16,
            'margin_footer' => 7,
            'tempDir' => $temporal,
            ...$opciones,
        ]);

        $empresa = Empresa::actual();
        $mpdf->SetTitle($titulo);
        $mpdf->SetAuthor($empresa?->razon_social ?? config('app.name'));
        $mpdf->SetCreator(config('app.name'));
        $mpdf->SetHTMLFooter(view('pdf.partials.pie', ['empresa' => $empresa])->render());

        $mpdf->WriteHTML(view($vista, [
            ...$datos,
            'empresa' => $empresa,
            'logo' => $this->logo($empresa),
        ])->render());

        return $mpdf->Output($titulo.'.pdf', Destination::STRING_RETURN);
    }

    /** Respuesta para mostrar el PDF en el navegador (vista previa) o descargarlo. */
    public function respuesta(string $contenido, string $nombre, bool $descargar = false): Response
    {
        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($descargar ? 'attachment' : 'inline').'; filename="'.$nombre.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function logo(?Empresa $empresa): ?string
    {
        if (! $empresa?->logo || ! Storage::disk('public')->exists($empresa->logo)) {
            return null;
        }

        return Storage::disk('public')->path($empresa->logo);
    }
}
