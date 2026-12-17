<?php

/**
 * Script temporal de análisis (solo lectura) para la carga del listado maestro.
 * Lee los dos xlsx de docs/ y reporta filas con código vacío o no parseable.
 * No usa base de datos. Se elimina al terminar la carga.
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$base = __DIR__.'/..';
$files = [
    'FO-GI-01' => $base.'/FO-GI-01 Listados maestro de documentos.xlsx',
    'FO-GI-02' => $base.'/FO-GI-02 Listados maestro de registros.xlsx',
];

function cellText($sheet, string $col, int $row): string
{
    $v = $sheet->getCell($col.$row)->getValue();
    if ($v === null) {
        return '';
    }
    if (is_float($v) || is_int($v)) {
        return (string) $v;
    }

    return trim(preg_replace('/\s+/u', ' ', (string) $v));
}

foreach ($files as $tag => $path) {
    echo str_repeat('=', 100), PHP_EOL, $tag, ' — ANOMALIAS', PHP_EOL, str_repeat('=', 100), PHP_EOL;

    $reader = IOFactory::createReader('Xlsx');
    $reader->setReadDataOnly(true);
    $book = $reader->load($path);

    foreach ($book->getWorksheetIterator() as $sheet) {
        if ($sheet->getSheetState() !== 'visible') {
            continue;
        }
        $title = $sheet->getTitle();
        $headerRow = null;
        for ($r = 1; $r <= 15; $r++) {
            if (stripos(cellText($sheet, 'A', $r), 'Código') !== false) {
                $headerRow = $r;
                break;
            }
        }
        if ($headerRow === null) {
            continue;
        }

        $lastRow = $sheet->getHighestDataRow();
        $issues = [];
        for ($r = $headerRow + 1; $r <= $lastRow; $r++) {
            $a = cellText($sheet, 'A', $r);
            $b = cellText($sheet, 'B', $r);
            $c = cellText($sheet, 'C', $r);
            $d = cellText($sheet, 'D', $r);

            if ($a === '' && $b === '' && $c === '') {
                continue;
            }

            $reason = null;
            if ($a === '') {
                $reason = 'CODIGO VACIO';
            } elseif (preg_match('/^([A-Za-z]{2,5}-[A-Za-z]{2,5}-\d{1,3})\s+(.*)$/u', $a) !== 1) {
                $reason = 'CODIGO NO PARSEABLE';
            }
            if ($reason !== null) {
                $issues[] = sprintf('R%-4d %-22s A=[%s] B=[%s] C=[%s] D=[%s]',
                    $r, $reason, mb_substr($a, 0, 70), mb_substr($b, 0, 24), mb_substr($c, 0, 18), mb_substr($d, 0, 30));
            }
        }

        if ($issues !== []) {
            echo PHP_EOL, '### HOJA "', $title, '" (header R', $headerRow, ') — ', count($issues), ' anomalias', PHP_EOL;
            foreach ($issues as $i) {
                echo '   ', $i, PHP_EOL;
            }
        }
    }

    $book->disconnectWorksheets();
    unset($book);
}
