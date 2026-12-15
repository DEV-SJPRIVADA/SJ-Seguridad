<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plantilla de carga masiva FO-GI-22.
 *
 * Fila 1 = claves internas (las lee el importador), fila 2 = etiquetas visibles.
 * Los catálogos se capturan por nombre y el importador los resuelve; si un
 * valor no existe, la fila se reporta como error sin guardar. El responsable
 * es texto libre y no se valida contra catálogo.
 * Solo se crean casos nuevos: no se actualizan registros existentes.
 */
class ServicioClienteImportTemplateExport
{
    /**
     * Claves internas en el mismo orden que lee `ServicioClienteImportService`.
     *
     * @return array<string, string>
     */
    public static function columns(): array
    {
        return [
            'consecutivo' => 'N° consecutivo (opcional: si viene se respeta; vacío = lo asigna el sistema)',
            'fecha_recepcion' => 'Fecha de recepción (AAAA-MM-DD, vacío = hoy)',
            'tipo_cliente' => 'Tipo de cliente (Interno / Externo)',
            'tipologia' => 'Tipología',
            'fuente' => 'Fuente',
            'cliente' => 'Nombre del cliente (solo Externo; si no está en la matriz comercial se guarda como histórico)',
            'ciudad' => 'Ciudad',
            'descripcion' => 'Descripción de la situación',
            'categoria' => 'Categoría',
            'correccion' => 'Corrección (acción inmediata)',
            'accion_realizar' => 'Acción a realizar',
            'responsable' => 'Responsable',
            'proceso' => 'Proceso (opcional)',
            'eficacia' => 'Eficacia (Abierto / En proceso / Cerrado)',
            'fecha_verificacion' => 'Fecha de verificación (AAAA-MM-DD, opcional)',
            'observaciones' => 'Observaciones de seguimiento (opcional; varias se separan con « | »)',
        ];
    }

    public function download(string $fileName = 'plantilla_fo_gi_22.xlsx'): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $colIndex = 1;

        foreach (self::columns() as $key => $label) {
            $col = Coordinate::stringFromColumnIndex($colIndex);

            $sheet->setCellValue($col.'1', $key);
            $sheet->getStyle($col.'1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle($col.'1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF003366');

            $sheet->setCellValue($col.'2', $label);
            $sheet->getStyle($col.'2')->getFont()->setItalic(true);

            $colIndex++;
        }

        // La fila de etiquetas queda visible; los datos empiezan en la fila 3.
        $sheet->freezePane('A3');

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
