<?php

namespace App\Support\Export;

use Dompdf\Dompdf;
use Dompdf\Options;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** PDF (plantillas Blade) y Excel comunes a los documentos de la obra. */
trait WritesDocuments
{
    private Writer $w;

    private function pdfResponse(string $view, array $data, string $name, string $orientation = 'portrait'): Response
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        // Sin recursos remotos ni PHP embebido: el HTML solo sale de nuestras plantillas.
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica', 'tempDir' => sys_get_temp_dir()]));
        $pdf->setPaper('letter', $orientation);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('Helvetica');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 26, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    private function openXlsx(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'obx');
        $this->w = new Writer;
        $this->w->openToFile($path);

        return $path;
    }

    private function xlsxResponse(string $path, string $name): BinaryFileResponse
    {
        $this->w->close();

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private function widths(array $w): void
    {
        foreach ($w as $i => $v) {
            $this->w->getCurrentSheet()->setColumnWidth($v, $i + 1);
        }
    }

    private function row(array $values, string $kind = 'normal'): void
    {
        $style = match ($kind) {
            'title' => (new Style)->setFontBold()->setFontSize(14),
            'bold' => (new Style)->setFontBold(),
            'head' => (new Style)->setFontBold()->setBackgroundColor('F3E3D7')->setShouldWrapText(),
            default => new Style,
        };
        // Los textos se escriben siempre como texto: Cell::fromValue() trataría "=…" como fórmula.
        $this->w->addRow(new Row(array_map(fn ($v) => is_string($v) ? new Cell\StringCell($v, null)
            : Cell::fromValue($v, is_float($v) ? (new Style)->setFormat('#,##0.00##') : null), $values), $style));
    }
}
