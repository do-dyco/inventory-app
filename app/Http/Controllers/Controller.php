<?php

namespace App\Http\Controllers;

use Dompdf\Dompdf;

abstract class Controller
{
    protected function pdf(string $view, array $data, string $filename)
    {
        $dompdf = new Dompdf();
        $dompdf->loadHtml(view($view, $data)->render());
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
