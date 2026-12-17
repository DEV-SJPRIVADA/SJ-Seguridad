<?php

/**
 * Análisis fino: códigos crudos, cruces FO-GI-01 vs FO-GI-02 y cobertura de campos.
 * Solo lectura del JSON de staging. No toca la base de datos.
 */
$json = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);
$rows = $json['filas'] ?? [];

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

// Cobertura de columnas por archivo
echo '== COBERTURA DE CAMPOS POR ARCHIVO ==', PHP_EOL;
foreach (['FO-GI-01', 'FO-GI-02'] as $arch) {
    $sub = array_filter($rows, fn ($r) => $r['archivo'] === $arch);
    $n = count($sub);
    echo PHP_EOL, '  ', $arch, ' (', $n, ' filas)', PHP_EOL;
    foreach (['tipo', 'origen', 'estado_doc', 'estado_act', 'almacen', 'version', 'fecha', 'retencion', 'disposicion', 'proceso'] as $c) {
        $vacios = count(array_filter($sub, fn ($r) => $r[$c] === null || $r[$c] === ''));
        printf("    %-12s vacios=%-4d (%d%%)\n", $c, $vacios, $n ? (int) round(100 * $vacios / $n) : 0);
    }
}

// Cruce entre archivos
echo PHP_EOL, '== CRUCE FO-GI-01 vs FO-GI-02 ==', PHP_EOL;
$porArch = [];
foreach ($rows as $r) {
    if ($r['codigo'] === null) {
        continue;
    }
    $porArch[$r['archivo']][norm($r['codigo'])][] = $r;
}
$solo1 = array_diff_key($porArch['FO-GI-01'] ?? [], $porArch['FO-GI-02'] ?? []);
$solo2 = array_diff_key($porArch['FO-GI-02'] ?? [], $porArch['FO-GI-01'] ?? []);
$ambos = array_intersect_key($porArch['FO-GI-01'] ?? [], $porArch['FO-GI-02'] ?? []);
echo '  Códigos solo en FO-GI-01: ', count($solo1), PHP_EOL;
echo '  Códigos solo en FO-GI-02: ', count($solo2), PHP_EOL;
echo '  Códigos en ambos:         ', count($ambos), PHP_EOL;
foreach ($ambos as $k => $g1) {
    $g2 = $porArch['FO-GI-02'][$k];
    printf("    %-14s GI01: %-58s | GI02: %s\n", $g1[0]['codigo'],
        mb_substr((string) $g1[0]['nombre'], 0, 56), mb_substr((string) $g2[0]['nombre'], 0, 40));
}

// Duplicados con código crudo
echo PHP_EOL, '== DUPLICADOS (código crudo) ==', PHP_EOL;
$grupos = [];
foreach ($rows as $r) {
    if ($r['codigo'] === null) {
        continue;
    }
    $grupos[norm($r['codigo'])][] = $r;
}
foreach ($grupos as $key => $g) {
    if (count($g) < 2) {
        continue;
    }
    $nombres = array_unique(array_map(fn ($x) => norm($x['nombre']), $g));
    $tipo = count($nombres) === 1 ? 'EXACTO  ' : 'CONFLICTO';
    $codigos = implode('|', array_unique(array_map(fn ($x) => $x['codigo'], $g)));
    echo PHP_EOL, '  [', $tipo, '] ', $codigos, ' x', count($g), PHP_EOL;
    foreach ($g as $x) {
        $campos = sprintf('tipo=%s origen=%s edoc=%s eact=%s alm=%s ret=%s disp=%s', $x['tipo'] ?? '-', $x['origen'] ?? '-',
            $x['estado_doc'] ?? '-', $x['estado_act'] ?? '-', $x['almacen'] ?? '-', $x['retencion'] ?? '-', $x['disposicion'] ?? '-');
        printf("      %-9s %-24s R%-4d %s\n           %s\n", $x['archivo'], mb_substr(trim($x['hoja']), 0, 24), $x['fila'],
            mb_substr((string) $x['nombre'], 0, 62), $campos);
    }
}

// Prefijos de código -> tipo inferido
echo PHP_EOL, '== PREFIJOS DE CODIGO ==', PHP_EOL;
$prefijos = [];
foreach ($rows as $r) {
    if ($r['codigo'] === null) {
        continue;
    }
    $p = explode('-', str_replace('.', '-', strtoupper((string) $r['codigo'])))[0];
    $prefijos[$p] = ($prefijos[$p] ?? 0) + 1;
}
arsort($prefijos);
foreach ($prefijos as $p => $n) {
    printf("  %-6s %4d\n", $p, $n);
}
