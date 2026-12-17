<?php

/** Revisa filas con fecha sospechosa o código mal separado. Solo lectura del JSON. */
$j = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);

echo "== FECHAS ANTERIORES A 1990 ==\n";
foreach ($j['filas'] as $r) {
    if ($r['fecha'] !== null && $r['fecha'] < '1990-01-01') {
        printf("  %s %s R%d | cod=%s | fecha=%s | texto=[%s]\n", $r['archivo'], trim($r['hoja']), $r['fila'],
            $r['codigo'] ?? '-', $r['fecha'], mb_substr($r['texto_crudo'], 0, 60));
    }
}

echo "\n== CODIGOS CON PREFIJO RARO (contienen FORMULARIO u otro patron) ==\n";
foreach ($j['filas'] as $r) {
    if ($r['codigo'] !== null && preg_match('/^[A-Z]+-[A-Z0-9]+-\d+[A-Z]{2,}$/', $r['codigo'])) {
        printf("  %s R%d | cod=[%s] | nombre=[%s]\n", $r['archivo'], $r['fila'], $r['codigo'],
            mb_substr((string) $r['nombre'], 0, 70));
        printf("      crudo=[%s]\n", mb_substr($r['texto_crudo'], 0, 110));
    }
}

echo "\n== FILAS DONDE version NO ES NUMERICO PERO fecha SI (posible desalineacion) ==\n";
foreach ($j['filas'] as $r) {
    $v = trim((string) ($r['version'] ?? ''));
    if ($v !== '' && ! preg_match('/^\d+$/', $v) && $r['fecha'] !== null && $r['fecha'] < '1990-01-01') {
        printf("  %s R%d | cod=%s | ver=[%s] fecha=%s\n", $r['archivo'], $r['fila'], $r['codigo'] ?? '-', $v, $r['fecha']);
    }
}
