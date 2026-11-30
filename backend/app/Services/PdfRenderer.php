<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

/**
 * Renders Blade views to PDF with Dompdf. DejaVu Sans covers the Uzbek Latin
 * and Cyrillic alphabets (including ʻ and ʼ); remote resources are disabled so
 * report content can never make the server fetch URLs.
 */
class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $title, string $institutionName, bool $landscape = false): string
    {
        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot(resource_path('views/pdf'));
        $options->setTempDir(storage_path('framework/cache'));

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $dompdf->loadHtml(view($view, [
            ...$data,
            'title' => $title,
            'institutionName' => $institutionName,
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d.m.Y H:i'),
        ])->render(), 'UTF-8');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 28, 'Sahifa {PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.45, 0.45, 0.5]);
        $canvas->page_text(36, $canvas->get_height() - 28, $institutionName.' · '.$title, $font, 8, [0.45, 0.45, 0.5]);

        return (string) $dompdf->output();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function download(string $filename, string $view, array $data, string $title, string $institutionName, bool $landscape = false): Response
    {
        return response($this->render($view, $data, $title, $institutionName, $landscape), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
