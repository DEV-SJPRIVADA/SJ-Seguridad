<?php

/**
 * Generador del SQL de staging para la carga del listado maestro de calidad.
 *
 * Lee FO-GI-01 y FO-GI-02 desde docs/, recorre sus hojas visibles y produce los
 * INSERT hacia `tmp_listado_maestro`. No abre conexión a la base de datos:
 * solo escribe archivos .sql/.json en esta carpeta.
 *
 * Script de apoyo de la carga (se elimina al cerrar). Solo lectura sobre los xlsx.
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

$base = dirname(__DIR__);
$files = [
    'FO-GI-01' => $base.'/FO-GI-01 Listados maestro de documentos.xlsx',
    'FO-GI-02' => $base.'/FO-GI-02 Listados maestro de registros.xlsx',
];
$outSql = __DIR__.'/carga_listado_maestro_datos.sql';
$outJson = __DIR__.'/carga_listado_maestro_datos.json';

/** Texto limpio de una celda (null -> ''). */
function cellText($sheet, string $col, int $row): string
{
    $v = $sheet->getCell($col.$row)->getValue();
    if ($v === null) {
        return '';
    }
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    if (is_float($v) || is_int($v)) {
        return (string) $v;
    }

    return trim((string) preg_replace('/\s+/u', ' ', (string) $v));
}

/** Escapa un valor para un INSERT de MySQL. */
function sqlv(?string $v): string
{
    if ($v === null) {
        return 'NULL';
    }
    $v = trim($v);
    if ($v === '') {
        return 'NULL';
    }

    return "'".str_replace(['\\', "'", "\r", "\n"], ['\\\\', "''", ' ', ' '], $v)."'";
}

/**
 * Separa "CODIGO Nombre" en [codigo, titulo].
 *
 * Tolera códigos con espacios internos ("FT- OP-07"), puntos ("FO.AD-39")
 * y títulos pegados sin espacio ("GR-P01-FR-02Formulario...").
 * Exige al menos un dígito en el código; si no lo hay, no es un código.
 *
 * @return array{0: ?string, 1: string}
 */
function splitCodigoNombre(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [null, ''];
    }

    // Patrón estricto: el último segmento del código son solo dígitos.
    // Evita que "F-GV-0178FORMULARIO..." capture "F-GV-0178FO" como código.
    $estricto = '[A-Za-z0-9]{1,6}(?:[-._]\s?[A-Za-z0-9]{1,6}){0,3}[-._]\s?\d{1,5}';

    // Patrón laxo (códigos cuyo último segmento es alfanumérico, p. ej. "8802-DB").
    $laxo = '[A-Za-z0-9]{1,6}(?:[-._]\s?[A-Za-z0-9]{1,6}){1,4}';

    foreach ([$estricto, $laxo] as $code) {
        // Caso 1: "CODIGO Titulo" separado por espacio.
        if (preg_match('/^('.$code.')\s+(.+)$/u', $raw, $m) === 1) {
            $norm = normalizeCode($m[1]);
            if (preg_match('/\d/', $norm) === 1) {
                return [$norm, trim($m[2])];
            }
        }

        // Caso 2: "CODIGOFormato Titulo" pegado, título con al menos una minúscula.
        // Exige minúscula en el resto para no partir textos todo en mayúsculas.
        if (preg_match('/^('.$code.')([A-ZÁÉÍÓÚÑÜ][A-Za-zÁÉÍÓÚÑÜáéíóúñ].*)$/u', $raw, $m) === 1
            && preg_match('/[a-záéíóúñ]/u', $m[2]) === 1) {
            $norm = normalizeCode($m[1]);
            if (preg_match('/\d/', $norm) === 1) {
                return [$norm, trim($m[2])];
            }
        }

        // Caso 3: solo el código, sin nombre.
        if (preg_match('/^('.$code.')$/u', $raw, $m) === 1) {
            $norm = normalizeCode($m[1]);
            if (preg_match('/\d/', $norm) === 1) {
                return [$norm, ''];
            }
        }
    }

    // Caso 4: título pegado SIN separador y todo en mayúsculas
    // ("F-GV-0178FORMULARIODEINFORMACION..."). Solo con el patrón estricto:
    // el código termina en dígitos, así que la frontera es inequívoca.
    if (preg_match('/^('.$estricto.')([A-ZÁÉÍÓÚÑÜ]{2,}.*)$/u', $raw, $m) === 1) {
        $norm = normalizeCode($m[1]);
        if (preg_match('/\d/', $norm) === 1) {
            return [$norm, trim($m[2])];
        }
    }

    return [null, $raw];
}

/** Normaliza un código: mayúsculas, sin espacios, puntos a guiones. */
function normalizeCode(string $code): string
{
    $code = strtoupper(trim($code));
    $code = str_replace([' ', '.'], ['', '-'], $code);
    $code = preg_replace('/-+/', '-', $code);

    return trim($code, '-');
}

$rows = [];
$reporte = [];

foreach ($files as $tag => $path) {
    if (! is_file($path)) {
        fwrite(STDERR, "No existe: {$path}\n");
        exit(1);
    }

    $reader = IOFactory::createReader('Xlsx');
    $reader->setReadDataOnly(true);
    $book = $reader->load($path);

    foreach ($book->getWorksheetIterator() as $sheet) {
        if ($sheet->getSheetState() !== 'visible') {
            continue;
        }
        $hoja = trim($sheet->getTitle());

        // Fila de encabezado: la que contiene "Código" en la columna A.
        $headerRow = null;
        for ($r = 1; $r <= 15; $r++) {
            if (stripos(cellText($sheet, 'A', $r), 'Código') !== false) {
                $headerRow = $r;
                break;
            }
        }
        if ($headerRow === null) {
            $reporte[] = sprintf('[%s] "%s": sin encabezado, omitida', $tag, $hoja);

            continue;
        }

        // Mapa semántico de columnas según el encabezado real de esta hoja.
        $map = [];
        foreach (range('A', 'M') as $col) {
            $label = mb_strtolower(cellText($sheet, $col, $headerRow));
            if ($label === '' || $col === 'A') {
                continue;
            }
            $hit = match (true) {
                str_contains($label, 'tipo de documento') => 'tipo',
                str_contains($label, 'estado del documento') => 'estado_doc',
                str_contains($label, 'estado de la actividad') => 'estado_act',
                str_contains($label, 'proceso') => 'proceso',
                str_contains($label, 'origen') => 'origen',
                str_contains($label, 'versi') => 'version',
                str_contains($label, 'fecha') || str_contains($label, 'actualiza') => 'fecha',
                str_contains($label, 'almacenamiento') || str_contains($label, 'formato') => 'almacen',
                str_contains($label, 'retenci') => 'retencion',
                str_contains($label, 'disposici') => 'disposicion',
                default => null,
            };
            if ($hit !== null && ! isset($map[$hit])) {
                $map[$hit] = $col;
            }
        }

        // Hoja "SST" de FO-GI-02: no trae columna de retención; H es Disposición Final.
        if (! isset($map['retencion']) && isset($map['almacen']) && ! isset($map['disposicion'])) {
            $map['disposicion'] = chr(ord($map['almacen']) + 1);
        }

        $lastRow = $sheet->getHighestDataRow();
        $enHoja = 0;
        for ($r = $headerRow + 1; $r <= $lastRow; $r++) {
            $crudo = cellText($sheet, 'A', $r);
            if ($crudo === '') {
                continue; // fila vacía o de formato residual del xlsx
            }

            [$codigo, $titulo] = splitCodigoNombre($crudo);

            // Fecha: serial de Excel o texto reconocible.
            // Ojo: en varias filas la celda "fecha" trae un año (2021, 2023...), que como
            // serial de Excel daría 1905. Se descarta cualquier número que parezca un año.
            $fechaIso = null;
            $fechaRaw = isset($map['fecha']) ? cellText($sheet, $map['fecha'], $r) : '';
            if ($fechaRaw !== '') {
                $num = is_numeric($fechaRaw) ? (float) $fechaRaw : null;

                if ($num !== null && $num >= 1900 && $num <= 2100) {
                    // Es un año escrito en la columna de fecha, no un serial: se ignora.
                    $fechaIso = null;
                } elseif ($num !== null && $num >= 32874 && $num < 60000) {
                    // Serial válido (>= 1990-01-01).
                    $fechaIso = ExcelDate::excelToDateTimeObject($num)->format('Y-m-d');
                } elseif ($num === null && ($ts = strtotime($fechaRaw)) !== false) {
                    $anio = (int) date('Y', $ts);
                    $fechaIso = ($anio >= 1990 && $anio <= 2100) ? date('Y-m-d', $ts) : null;
                }
            }

            // Versión: "N/A", "NA", "S/N" son ruido, no una versión real.
            $versionRaw = isset($map['version']) ? cellText($sheet, $map['version'], $r) : '';
            $version = preg_match('/^(n\.?\/?a\.?|s\.?\/?n\.?|-+)$/iu', $versionRaw) === 1 ? '' : $versionRaw;

            $rows[] = [
                'archivo' => $tag,
                'hoja' => $hoja,
                'fila' => $r,
                'codigo' => $codigo,
                'nombre' => $titulo !== '' ? $titulo : ($codigo ?? $crudo),
                'texto_crudo' => $crudo,
                'proceso' => isset($map['proceso']) ? cellText($sheet, $map['proceso'], $r) : '',
                'tipo' => isset($map['tipo']) ? cellText($sheet, $map['tipo'], $r) : '',
                'origen' => isset($map['origen']) ? cellText($sheet, $map['origen'], $r) : '',
                'estado_doc' => isset($map['estado_doc']) ? cellText($sheet, $map['estado_doc'], $r) : '',
                'estado_act' => isset($map['estado_act']) ? cellText($sheet, $map['estado_act'], $r) : '',
                'almacen' => isset($map['almacen']) ? cellText($sheet, $map['almacen'], $r) : '',
                'version' => $version,
                'fecha' => $fechaIso,
                'retencion' => isset($map['retencion']) ? cellText($sheet, $map['retencion'], $r) : '',
                'disposicion' => isset($map['disposicion']) ? cellText($sheet, $map['disposicion'], $r) : '',
            ];
            $enHoja++;
        }

        $reporte[] = sprintf('[%s] "%-34s" header=R%-2d filas=%-4d cols=%s',
            $tag, $hoja, $headerRow, $enHoja, implode(',', array_keys($map)));
    }

    $book->disconnectWorksheets();
    unset($book);
}

// --- SQL de staging (todas las filas crudas, sin deduplicar) ---
$sql = [
    '-- ============================================================================',
    '-- Carga del listado maestro de calidad: FO-GI-01 + FO-GI-02',
    '-- Generado: '.date('Y-m-d H:i').' desde los xlsx originales de docs/',
    '-- Destino: tabla de paso tmp_listado_maestro (NO escribe en quality_documents)',
    '-- Filas: '.count($rows),
    '-- ============================================================================',
    '',
];

foreach (array_chunk($rows, 100) as $chunk) {
    $sql[] = 'INSERT INTO tmp_listado_maestro';
    $sql[] = '  (archivo, hoja, fila_origen, codigo, nombre, texto_crudo, proceso, tipo, origen,';
    $sql[] = '   estado_doc, estado_act, almacenamiento, version, fecha_actualiza, retencion, disposicion)';
    $sql[] = 'VALUES';
    $vals = [];
    foreach ($chunk as $row) {
        $vals[] = sprintf(
            '  (%s, %s, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)',
            sqlv($row['archivo']), sqlv($row['hoja']), $row['fila'],
            sqlv($row['codigo']), sqlv($row['nombre']), sqlv($row['texto_crudo']),
            sqlv($row['proceso']), sqlv($row['tipo']), sqlv($row['origen']),
            sqlv($row['estado_doc']), sqlv($row['estado_act']), sqlv($row['almacen']),
            sqlv($row['version']), sqlv($row['fecha']), sqlv($row['retencion']), sqlv($row['disposicion'])
        );
    }
    $sql[] = implode(",\n", $vals).';';
    $sql[] = '';
}

file_put_contents($outSql, implode("\n", $sql));
file_put_contents($outJson, json_encode(['generado' => date('c'), 'filas' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// --- Reporte a consola ---
$conCodigo = array_filter($rows, fn ($r) => $r['codigo'] !== null);
$sinCodigo = array_filter($rows, fn ($r) => $r['codigo'] === null);
$codigos = [];
foreach ($conCodigo as $r) {
    $codigos[$r['codigo']][] = $r;
}

echo 'SQL staging: ', $outSql, PHP_EOL;
echo 'JSON datos:  ', $outJson, PHP_EOL, PHP_EOL;
echo 'FILAS TOTALES: ', count($rows), PHP_EOL;
echo '  con codigo:  ', count($conCodigo), PHP_EOL;
echo '  sin codigo:  ', count($sinCodigo), PHP_EOL;
echo '  codigos unicos: ', count($codigos), PHP_EOL, PHP_EOL;

echo '-- Por hoja --', PHP_EOL;
foreach ($reporte as $l) {
    echo '  ', $l, PHP_EOL;
}

echo PHP_EOL, '-- SIN CODIGO (', count($sinCodigo), ') --', PHP_EOL;
foreach ($sinCodigo as $r) {
    printf("  %-9s %-26s R%-4d tipo=%-18s | %s\n", $r['archivo'], mb_substr($r['hoja'], 0, 26), $r['fila'],
        mb_substr($r['tipo'], 0, 18), mb_substr($r['texto_crudo'], 0, 68));
}

echo PHP_EOL, '-- DUPLICADOS (', count(array_filter($codigos, fn ($g) => count($g) > 1)), ' grupos) --', PHP_EOL;
foreach ($codigos as $code => $g) {
    if (count($g) < 2) {
        continue;
    }
    $nombres = array_unique(array_map(fn ($x) => mb_strtoupper($x['nombre']), $g));
    $tipo = count($nombres) === 1 ? 'EXACTO  ' : 'CONFLICTO';
    printf("  [%s] %-14s x%d  %s\n", $tipo, $code, count($g),
        implode(' | ', array_map(fn ($x) => $x['archivo'].' R'.$x['fila'], $g)));
    if ($tipo === 'CONFLICTO') {
        foreach ($g as $x) {
            echo '        - ', mb_substr($x['nombre'], 0, 78), PHP_EOL;
        }
    }
}
