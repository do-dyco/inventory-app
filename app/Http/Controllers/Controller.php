<?php

namespace App\Http\Controllers;

use Dompdf\Dompdf;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function tableTerm(Request $request, string $key): string
    {
        $value = $request->query->all()[$key] ?? '';

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    protected function tableDate(Request $request, string $key): string
    {
        $value = $this->tableTerm($request, $key);
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
            return '';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : '';
    }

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
