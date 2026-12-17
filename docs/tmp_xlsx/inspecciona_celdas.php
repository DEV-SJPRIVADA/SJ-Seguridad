<?php

/**
 * Inspecciona celdas concretas del xlsx para validar fechas y códigos.
 * Solo lectura sobre el archivo. No toca la base de datos.
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$path = dirname(__DIR__).'/FO-GI-01 Listados maestro de documentos.xlsx';
$reader = IOFactory::createReader('Xlsx');
$reader->setReadDataOnly(false); // con estilos, para ver el formato real
$book = $reader->load($path);

$casos = [
    ['Gestión Juridica', 'G18', 'SUS-GE-FR-015 fecha'],
    ['Gestión Juridica', 'F18', 'SUS-GE-FR-015 version'],
    ['Gestión Juridica', 'A18', 'SUS-GE-FR-015 codigo'],
    ['FO-GI-01 SGI', 'A23', 'F-GV-0178 celda cruda'],
    ['FO-GI-01 SGI', 'G23', 'F-GV-0178 fecha'],
    ['FO-GI-01 SGI', 'F23', 'F-GV-0178 version'],
];

foreach ($casos as [$hoja, $celda, $etiqueta]) {
    $sheet = $book->getSheetByName($hoja);
    if ($sheet === null) {
        echo $etiqueta, ': hoja no encontrada', PHP_EOL;

        continue;
    }
    $cell = $sheet->getCell($celda);
    $valor = $cell->getValue();
    $formatted = $sheet->getCell($celda)->getFormattedValue();
    $format = $cell->getStyle()->getNumberFormat()->getFormatCode();

    printf("%-28s %-4s valor=[%s] tipo=%s formatted=[%s] formato=[%s]\n",
        $etiqueta, $celda,
        is_scalar($valor) ? (string) $valor : gettype($valor),
        $cell->getDataType(), $formatted, $format);
}

$book->disconnectWorksheets();
