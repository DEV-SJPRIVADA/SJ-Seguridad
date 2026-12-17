<?php

/**
 * Lista compacta de códigos normalizados para cruzar contra la BD.
 * Solo imprime; no toca la base de datos.
 */
$json = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);
$rows = $json['filas'] ?? [];

$codes = [];
foreach ($rows as $r) {
    if ($r['codigo'] !== null) {
        $codes[$r['codigo']] = true;
    }
}
$list = array_keys($codes);
sort($list);

echo 'TOTAL ', count($list), PHP_EOL;
echo implode(',', $list), PHP_EOL;
