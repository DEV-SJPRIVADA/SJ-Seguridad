<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plantilla de importación de turnos.
 *
 * Fila 1: encabezados que lee el importador. Fila 2: ejemplo de uso.
 */
class NominaTurnosImportTemplateExport
{
    /**
     * @var array<string, array{label: string, ejemplo: string}>
     */
    private const COLUMNAS = [
        'FECHA' => ['label' => 'Fecha del turno (DD/MM/AAAA)', 'ejemplo' => '02/01/2026'],
        'CEDULA' => ['label' => 'Cédula del empleado registrado en Nómina', 'ejemplo' => '1089000028-PRUEBA'],
        'ENTRADA1' => ['label' => 'Entrada del primer turno (HH:MM)', 'ejemplo' => '06:00'],
        'SALIDA1' => ['label' => 'Salida del primer turno (HH:MM)', 'ejemplo' => '14:00'],
        'ENTRADA2' => ['label' => 'Entrada del segundo turno (opcional)', 'ejemplo' => ''],
        'SALIDA2' => ['label' => 'Salida del segundo turno (opcional)', 'ejemplo' => ''],
    ];

    public function download(string $fileName = 'plantilla_turnos_nomina.xlsx'): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Turnos');

        $colIndex = 1;

        foreach (self::COLUMNAS as $key => $columna) {
            $col = Coordinate::stringFromColumnIndex($colIndex);

            $sheet->setCellValue($col.'1', $key);
            $sheet->getStyle($col.'1')->getFont()->setBold(true);
            $sheet->setCellValue($col.'2', $columna['ejemplo']);
            $sheet->getComment($col.'2')->getText()->createText($columna['label']);

            $colIndex++;
        }

        $sheet->getStyle('A1:F1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->freezePane('A3');

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
