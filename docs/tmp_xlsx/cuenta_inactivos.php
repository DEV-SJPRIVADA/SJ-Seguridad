<?php

/** Cuenta inactivos y verifica distribución por área tras el ETL. Solo lectura. */
$j = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);

// Réplica mínima de la lógica de exclusión para contar.
$eliminados = [];
foreach ($j['filas'] as $r) {
    if (mb_strtoupper(trim((string) $r['estado_doc'])) === 'ELIMINADO') {
        $eliminados[$r['codigo'] ?? ('(sin codigo) '.$r['fila'])] = $r;
    }
}

echo 'Filas con estado ELIMINADO: ', count($eliminados), PHP_EOL;
foreach ($eliminados as $c => $r) {
    echo '  ', $c, ' x', $r['fila'], ' | ', mb_substr((string) $r['nombre'], 0, 55), PHP_EOL;
}
