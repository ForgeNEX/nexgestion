<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

class PdfRenderer
{
    private function build(): Dompdf
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $options->set('chroot', dirname(__DIR__, 2));

        return new Dompdf($options);
    }

    /**
     * Renderiza HTML a PDF y devuelve el binario.
     */
    public function render(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $pdf = $this->build();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper($paper, $orientation);
        $pdf->render();
        return (string) $pdf->output();
    }

    /**
     * Envía el PDF como descarga directa (termina la request).
     */
    public function download(string $html, string $filename, string $paper = 'A4', string $orientation = 'portrait'): never
    {
        $this->sendHeaders($filename, 'attachment');
        echo $this->render($html, $paper, $orientation);
        exit;
    }

    /**
     * Envía el PDF para visualización inline en el navegador (termina la request).
     */
    public function inline(string $html, string $filename, string $paper = 'A4', string $orientation = 'portrait'): never
    {
        $this->sendHeaders($filename, 'inline');
        echo $this->render($html, $paper, $orientation);
        exit;
    }

    private function sendHeaders(string $filename, string $disposition): void
    {
        $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
        header('Content-Type: application/pdf');
        header("Content-Disposition: {$disposition}; filename=\"{$safe}\"");
        header('Cache-Control: private, max-age=0, must-revalidate');
    }
}
