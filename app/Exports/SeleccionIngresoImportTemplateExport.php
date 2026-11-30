<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plantilla vacía de la carga masiva de ingresos (Selección).
 * Usa las etiquetas de config('seleccion.ingreso_import.columns'), las mismas
 * que acepta el importador.
 */
class SeleccionIngresoImportTemplateExport
{
    public function download(string $fileName = 'plantilla_ingresos_seleccion.xlsx'): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ingresos');

        /** @var array<string, string> $columns */
        $columns = config('seleccion.ingreso_import.columns', []);
        /** @var list<string> $required */
        $required = config('seleccion.ingreso_import.required_columns', []);
        $requiredLabels = [];

        foreach ($required as $key) {
            if (isset($columns[$key])) {
                $requiredLabels[] = $columns[$key];
            }
        }

        $colIndex = 1;
        foreach ($columns as $label) {
            $letter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($letter.'1', $label);

            // Obligatorias con asterisco y énfasis para que se distingan a simple vista.
            $isRequired = in_array($label, $requiredLabels, true);
            $sheet->getStyle($letter.'1')->getFont()->setBold(true);
            $sheet->getStyle($letter.'1')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB($isRequired ? 'FF003366' : 'FF64748B');
            $sheet->getStyle($letter.'1')->getFont()->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($letter.'1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getColumnDimension($letter)->setWidth(22);

            $colIndex++;
        }

        $sheet->freezePane('A2');
        $sheet->getRowDimension(1)->setRowHeight(32);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
