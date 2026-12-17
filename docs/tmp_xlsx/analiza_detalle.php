<?php

/**
 * Detalle de prefijos ambiguos, estados especiales y hoja PERFILES.
 * Solo lectura del JSON de staging. No toca la base de datos.
 */
$json = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);
$rows = $json['filas'] ?? [];

/**
 * Primer segmento del código (prefijo de tipo documental).
 */
function pre(string $code): string
{
    $c = strtoupper(str_replace('.', '-', $code));

    return explode('-', $c)[0];
}

echo '== PREFIJOS A CLASIFICAR (muestra de nombres) ==', PHP_EOL;
$interes = ['PT', 'PG', 'COM', 'DG', 'GI', 'GF', 'FOR', '8802', 'F', 'E', 'SUS', 'GR', 'GAF', 'MA', 'PL', 'RG', 'CA', 'PO'];
$vistos = [];
foreach ($rows as $r) {
    if ($r['codigo'] === null) {
        continue;
    }
    $p = pre((string) $r['codigo']);
    if (! in_array($p, $interes, true)) {
        continue;
    }
    if (($vistos[$p] ?? 0) >= 4) {
        continue;
    }
    $vistos[$p] = ($vistos[$p] ?? 0) + 1;
    printf("  %-5s %-16s %-24s %s\n", $p, $r['codigo'], mb_substr(trim($r['hoja']), 0, 24), mb_substr((string) $r['nombre'], 0, 58));
}

echo PHP_EOL, '== ESTADOS ESPECIALES ==', PHP_EOL;
foreach ($rows as $r) {
    $e = mb_strtoupper(trim((string) $r['estado_doc']));
    if (in_array($e, ['ELIMINADO', 'MODIFICACIÓN', 'MODIFICACION'], true)) {
        printf("  %-10s %-9s %-24s R%-4d %-14s %s\n", $e, $r['archivo'], mb_substr(trim($r['hoja']), 0, 24),
            $r['fila'], $r['codigo'] ?? '(sin codigo)', mb_substr((string) $r['nombre'], 0, 50));
    }
}

echo PHP_EOL, '== HOJA PERFILES vs GESTION HUMANA (FO-GI-01) ==', PHP_EOL;
$gh = array_filter($rows, fn ($r) => $r['archivo'] === 'FO-GI-01' && trim($r['hoja']) === 'Gestión Humana');
$pf = array_filter($rows, fn ($r) => $r['archivo'] === 'FO-GI-01' && trim($r['hoja']) === 'PERFILES');
$ghCodes = [];
foreach ($gh as $r) {
    if ($r['codigo']) {
        $ghCodes[mb_strtoupper($r['codigo'])] = $r;
    }
}
$pfCodes = [];
foreach ($pf as $r) {
    if ($r['codigo']) {
        $pfCodes[mb_strtoupper($r['codigo'])] = $r;
    }
}
echo '  Gestión Humana: ', count($gh), ' filas, ', count($ghCodes), ' códigos', PHP_EOL;
echo '  PERFILES:       ', count($pf), ' filas, ', count($pfCodes), ' códigos', PHP_EOL;
$soloPf = array_diff_key($pfCodes, $ghCodes);
$soloGh = array_diff_key($ghCodes, $pfCodes);
echo '  Solo en PERFILES: ', count($soloPf), PHP_EOL;
foreach (array_slice($soloPf, 0, 10, true) as $c => $r) {
    echo '      ', $c, ' => ', mb_substr((string) $r['nombre'], 0, 60), PHP_EOL;
}
echo '  Solo en Gestión Humana: ', count($soloGh), PHP_EOL;
foreach (array_slice($soloGh, 0, 10, true) as $c => $r) {
    echo '      ', $c, ' => ', mb_substr((string) $r['nombre'], 0, 60), PHP_EOL;
}

echo PHP_EOL, '== FILAS SIN CODIGO (las 33, para revision manual) ==', PHP_EOL;
foreach ($rows as $r) {
    if ($r['codigo'] !== null) {
        continue;
    }
    printf("  %-9s %-28s R%-4d tipo=%-18s proc=%-30s %s\n", $r['archivo'], mb_substr(trim($r['hoja']), 0, 28),
        $r['fila'], mb_substr((string) $r['tipo'], 0, 18), mb_substr((string) $r['proceso'], 0, 30),
        mb_substr((string) $r['nombre'], 0, 60));
}

echo PHP_EOL, '== PROCESOS CRUDOS (hoja -> valores) ==', PHP_EOL;
$map = [];
foreach ($rows as $r) {
    $k = trim((string) $r['hoja']);
    $v = trim((string) $r['proceso']);
    $map[$r['archivo'].' | '.$k][$v] = ($map[$r['archivo'].' | '.$k][$v] ?? 0) + 1;
}
ksort($map);
foreach ($map as $hoja => $vals) {
    echo '  ', $hoja, PHP_EOL;
    arsort($vals);
    foreach ($vals as $v => $n) {
        printf("      %4d  [%s]\n", $n, $v);
    }
}
