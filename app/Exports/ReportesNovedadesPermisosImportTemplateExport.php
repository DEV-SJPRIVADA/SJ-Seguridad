<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plantilla vacía de la carga masiva de MT-GH-04 Permisos.
 *
 * Usa las etiquetas de config('reportes_novedades.permisos_import.columns'),
 * las mismas que acepta el importador (comparación sin tildes ni mayúsculas).
 */
class ReportesNovedadesPermisosImportTemplateExport
{
    public function download(string $fileName = 'plantilla_permisos_novedades.xlsx'): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Permisos');

        /** @var array<string, string> $columns */
        $columns = config('reportes_novedades.permisos_import.columns', []);
        /** @var list<string> $required */
        $required = config('reportes_novedades.permisos_import.required_columns', []);
        $requiredLabels = [];

        foreach ($required as $key) {
            if (isset($columns[$key])) {
                $requiredLabels[] = $columns[$key];
            }
        }

        $colIndex = 1;
        foreach ($columns as $label) {
            $letter = Coordinate::stringFromColumnIndex($colIndex);

            // Obligatorias con fondo azul corporativo y asterisco para distinguirlas.
            $isRequired = in_array($label, $requiredLabels, true);
            $sheet->setCellValue($letter.'1', $isRequired ? $label.' *' : $label);
            $sheet->getStyle($letter.'1')->getFont()->setBold(true);
            $sheet->getStyle($letter.'1')->getFont()->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($letter.'1')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB($isRequired ? 'FF003366' : 'FF64748B');
            $sheet->getStyle($letter.'1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getColumnDimension($letter)->setWidth(20);

            $colIndex++;
        }

        $sheet->freezePane('A2');
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Hoja de ayuda con el diccionario de columnas y las reglas de la carga.
        $help = $spreadsheet->createSheet();
        $help->setTitle('Instrucciones');
        $help->setCellValue('A1', 'Carga masiva de Permisos (MT-GH-04)');
        $help->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $helpRows = [
            ['Columna', 'Obligatoria', 'Descripción'],
            ['CÉDULA', 'Sí', 'Número de documento del empleado.'],
            ['NOMBRE', 'No', 'Si se deja vacío se toma el nombre de Ficha empleados; sin ficha es obligatorio.'],
            ['TIPO', 'No', 'Tipo de vinculación u observación libre del empleado.'],
            ['CARGO', 'No', 'Cargo del empleado.'],
            ['NOVEDAD', 'Sí', 'Debe coincidir con el catálogo de Permisos (por ejemplo: LUTO, MATRIMONIO).'],
            ['DÍAS', 'No', 'Días de la novedad. Si se deja vacío se calculan entre fecha inicio y fecha fin.'],
            ['FECHA INICIO', 'Sí', 'Formato AAAA-MM-DD o fecha de Excel.'],
            ['FECHA FIN', 'No', 'Si se deja vacío se toma igual a la fecha inicio.'],
            ['MARCA GH', 'No', 'Sí / No (o 1 / 0). Vacío equivale a No.'],
        ];

        $row = 3;
        foreach ($helpRows as $cells) {
            foreach ($cells as $index => $value) {
                $help->setCellValue(Coordinate::stringFromColumnIndex($index + 1).$row, $value);
                if ($row === 3) {
                    $help->getStyle(Coordinate::stringFromColumnIndex($index + 1).'3')->getFont()->setBold(true);
                }
            }
            $row++;
        }

        $help->getColumnDimension('A')->setWidth(24);
        $help->getColumnDimension('B')->setWidth(14);
        $help->getColumnDimension('C')->setWidth(90);

        $row += 1;
        $help->setCellValue('A'.$row, 'Reglas de la carga:');
        $help->getStyle('A'.$row)->getFont()->setBold(true);
        $row++;

        foreach ([
            'Solo agrega registros: no borra ni actualiza los existentes.',
            'Si ya existe la misma cédula con la misma fecha inicio y la misma novedad, la fila se omite y se reporta como duplicada.',
            'Si una fila se cruza con novedades de Vacaciones, Incapacidades o Retiros, la carga pedirá confirmación explícita antes de guardar.',
            'Las filas con error no bloquean el resto: al final se muestra el resumen y se puede descargar el reporte.',
        ] as $rule) {
            $help->setCellValue('A'.$row, '• '.$rule);
            $help->mergeCells('A'.$row.':C'.$row);
            $row++;
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            // La hoja de la plantilla queda activa al abrir el archivo.
            $spreadsheet->setActiveSheetIndex(0);
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
