<?php

/** Lista las filas sin proceso y las de versión no numérica. Solo lectura del JSON. */
$j = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);

echo "== SIN PROCESO ==\n";
foreach ($j['filas'] as $r) {
    if (trim((string) $r['proceso']) === '') {
        echo $r['archivo'], ' | ', trim($r['hoja']), ' | R', $r['fila'], ' | ',
        $r['codigo'] ?? '(sin codigo)', ' | ', mb_substr((string) $r['nombre'], 0, 50),
        ' | edoc=', $r['estado_doc'], "\n";
    }
}

echo "\n== VERSION NO NUMERICA ==\n";
$n = 0;
foreach ($j['filas'] as $r) {
    $v = trim((string) ($r['version'] ?? ''));
    if ($v !== '' && ! preg_match('/^\d+$/', $v)) {
        echo $r['archivo'], ' R', $r['fila'], ' | ', $r['codigo'] ?? '-', ' | ver=[', $v, '] | ',
        mb_substr((string) $r['nombre'], 0, 46), "\n";
        $n++;
    }
}
echo 'Total: ', $n, "\n";

echo "\n== ORIGEN EXTERNO EN FO-GI-01 ==\n";
$n = 0;
foreach ($j['filas'] as $r) {
    if (mb_strtoupper(trim((string) $r['origen'])) === 'EXTERNO') {
        $n++;
    }
}
echo 'Total externos: ', $n, "\n";
