<?php

/**
 * Análisis de deduplicación y mapeo a catálogos (solo lectura, sin BD).
 * Lee el volcado JSON generado por genera_sql_datos.php.
 */
$json = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);
$rows = $json['filas'] ?? [];

/** Normaliza para comparar: mayúsculas, sin tildes, sin puntuación. */
function norm(?string $s): string
{
    if ($s === null) {
        return '';
    }
    $s = mb_strtoupper(trim($s));
    $s = strtr($s, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U']);
    $s = preg_replace('/[^A-Z0-9]+/u', ' ', $s);

    return trim(preg_replace('/\s+/', ' ', $s));
}

echo 'Filas leídas: ', count($rows), PHP_EOL;

$conCodigo = array_filter($rows, fn ($r) => $r['codigo'] !== null);
$sinCodigo = array_filter($rows, fn ($r) => $r['codigo'] === null);

echo 'Con código: ', count($conCodigo), ' | Sin código: ', count($sinCodigo), PHP_EOL;

// ---- Agrupar por código normalizado ----
$grupos = [];
foreach ($conCodigo as $r) {
    $grupos[norm($r['codigo'])][] = $r;
}

$dupExacto = [];
$dupConflicto = [];
foreach ($grupos as $key => $g) {
    if (count($g) < 2) {
        continue;
    }
    if (count(array_unique(array_map(fn ($x) => norm($x['nombre']), $g))) === 1) {
        $dupExacto[$key] = $g;
    } else {
        $dupConflicto[$key] = $g;
    }
}

echo PHP_EOL, str_repeat('=', 90), PHP_EOL;
echo 'DUPLICADOS EXACTOS (mismo código + mismo nombre): ', count($dupExacto), ' grupos', PHP_EOL;
echo str_repeat('=', 90), PHP_EOL;
$descartables = 0;
foreach ($dupExacto as $key => $g) {
    $descartables += count($g) - 1;
    $fuentes = implode(' + ', array_map(fn ($x) => $x['archivo'].'/'.trim($x['hoja']).'/R'.$x['fila'], $g));
    printf("  %-14s x%d  %s\n      %s\n", $key, count($g), mb_substr((string) $g[0]['nombre'], 0, 66), $fuentes);
}
echo PHP_EOL, '  -> Filas redundantes descartables: ', $descartables, PHP_EOL;

echo PHP_EOL, str_repeat('=', 90), PHP_EOL;
echo 'DUPLICADOS CON CONFLICTO (mismo código, nombre distinto): ', count($dupConflicto), ' grupos', PHP_EOL;
echo str_repeat('=', 90), PHP_EOL;
foreach ($dupConflicto as $key => $g) {
    echo PHP_EOL, '  ', $key, ' x', count($g), PHP_EOL;
    foreach ($g as $x) {
        printf("      %-9s %-30s R%-4d %s\n", $x['archivo'], '"'.trim($x['hoja']).'"', $x['fila'], mb_substr((string) $x['nombre'], 0, 66));
    }
}

echo PHP_EOL, str_repeat('=', 90), PHP_EOL;
echo 'TOTALES', PHP_EOL;
echo str_repeat('=', 90), PHP_EOL;
echo '  Códigos únicos: ', count($grupos), PHP_EOL;
echo '  Filas finales si se dedupe por código: ', count($grupos) + 0, PHP_EOL;

// ---- Catálogos ----
$cat = [
    'proceso' => [
        'GESTION GERENCIAL', 'GESTION INTEGRAL Y SERVICIO AL CLIENTE', 'GESTION OPERATIVA',
        'CENTRAL DE MONITOREO', 'COMERCIAL Y SERVICIOS CONEXOS', 'GESTION HUMANA',
        'GESTION ADMINISTRATIVA', 'GESTION FINANCIERA', 'GESTION DOCUMENTAL', 'GESTION TIC',
        'SEGURIDAD Y SALUD EN EL TRABAJO', 'GESTION JURIDICA', 'GESTION PLANEACION Y PROGRAMACION',
    ],
    'tipo' => [
        'DOCUMENTO GENERAL', 'PROCEDIMIENTO', 'FORMATO', 'CARACTERIZACION', 'INSTRUCTIVO', 'PROGRAMA',
        'MANUAL', 'REGLAMENTO', 'POLITICA', 'INDICADOR DE GESTION', 'PROTOCOLO', 'PERFIL DE CARGO',
        'FORMULARIO', 'PLAN', 'MATRIZ',
    ],
    'origen' => ['INTERNO', 'EXTERNO'],
    'estado_doc' => ['ELABORACION', 'REVISION', 'APROBADO'],
    'estado_act' => ['PENDIENTE', 'EN PROCESO', 'ACTUALIZADA'],
    'almacen' => ['DIGITAL', 'IMPRESO', 'DIGITAL E IMPRESO'],
];

foreach ($cat as $campo => $permitidos) {
    $fuera = [];
    foreach ($rows as $r) {
        if ($r[$campo] === null) {
            continue;
        }
        $n = norm($r[$campo]);
        if (! in_array($n, $permitidos, true)) {
            $fuera[$r[$campo]] = ($fuera[$r[$campo]] ?? 0) + 1;
        }
    }
    arsort($fuera);
    echo PHP_EOL, '== FUERA DE CATALOGO: ', $campo, ' (', count($fuera), ' valores distintos) ==', PHP_EOL;
    foreach ($fuera as $v => $n) {
        printf("  %5d  [%s]  norm=[%s]\n", $n, $v, norm((string) $v));
    }
}

echo PHP_EOL, '== NULOS POR CAMPO ==', PHP_EOL;
foreach (['proceso', 'tipo', 'origen', 'estado_doc', 'estado_act', 'almacen', 'version', 'fecha', 'retencion', 'disposicion'] as $campo) {
    $n = count(array_filter($rows, fn ($r) => $r[$campo] === null));
    printf("  %-14s %4d nulos de %d\n", $campo, $n, count($rows));
}

// ---- Códigos sin formato estándar (posible revisión manual) ----
echo PHP_EOL, '== CODIGOS QUE NO CUMPLEN EL PATRON XX-XX-00 ==', PHP_EOL;
$irregulares = [];
foreach ($conCodigo as $r) {
    if (preg_match('/^[A-Za-z]{2,5}-[A-Za-z]{2,5}-\d{1,3}$/u', (string) $r['codigo']) !== 1) {
        $irregulares[] = $r;
    }
}
echo '  Total: ', count($irregulares), PHP_EOL;
foreach (array_slice($irregulares, 0, 40) as $r) {
    printf("  %-9s %-30s R%-4d cod=[%s] nom=[%s]\n", $r['archivo'], '"'.trim($r['hoja']).'"', $r['fila'],
        mb_substr((string) $r['codigo'], 0, 24), mb_substr((string) $r['nombre'], 0, 50));
}
if (count($irregulares) > 40) {
    echo '  ... y ', count($irregulares) - 40, ' más', PHP_EOL;
}
