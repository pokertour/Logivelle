<?php

namespace App\Http\Controllers;

use App\Reports;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;

final class ReportExport
{
    public function __invoke(Request $request, string $format)
    {
        $input = $request->validate([
            'application' => 'required|integer|min:0', 'cadence' => 'required|in:daily,weekly,monthly',
            'compare' => 'required|boolean', 'date' => 'required|date_format:Y-m-d|after:1970-01-01|before_or_equal:today',
        ]);
        $report = Reports::build($request->user(), (int) $input['application'], $input['cadence'], (bool) $input['compare'], $input['date']);
        $body = view('reports.export', compact('report'))->render();
        if ($format === 'pdf') {
            $options = new Options;
            $options->setIsRemoteEnabled(false);
            $options->setIsPhpEnabled(false);
            $options->setIsJavascriptEnabled(false);
            $pdf = new Dompdf($options);
            $pdf->loadHtml($body, 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();
            $body = $pdf->output();
        }

        return response($body, 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="logivelle-'.$report['cadence'].'-'.$report['from'].'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
