<?php

/**
 * ETL final de la carga del listado maestro (FO-GI-01 + FO-GI-02).
 *
 * Parte del JSON de staging, deduplica, fusiona los códigos presentes en ambos
 * archivos, mapea los catálogos reales de config('quality-documents') y genera:
 *   - 03-staging-datos.sql  (INSERT a tmp_listado_maestro, 811 filas crudas)
 *   - 05-carga.sql          (INSERT deduplicado a quality_documents + áreas)
 *   - 06-verificacion.sql   (consultas de control)
 *
 * No abre conexión a la base de datos: solo escribe archivos .sql.
 */
$json = json_decode(file_get_contents(__DIR__.'/carga_listado_maestro_datos.json'), true);
$rows = $json['filas'] ?? [];

if ($rows === []) {
    fwrite(STDERR, "JSON vacío.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Catálogos reales (config/quality-documents.php + config/access.php)
// ---------------------------------------------------------------------------

/** Etiqueta normalizada -> clave del catálogo. */
const PROCESOS = [
    'GESTION GERENCIAL' => 'gestion_gerencial',
    'GESTION INTEGRAL Y SERVICIO AL CLIENTE' => 'gestion_integral_servicio_cliente',
    'GESTION OPERATIVA' => 'gestion_operativa',
    'CENTRAL DE MONITOREO' => 'central_monitoreo',
    'COMERCIAL Y SERVICIOS CONEXOS' => 'comercial_servicios_conexos',
    'GESTION HUMANA' => 'gestion_humana',
    'GESTION ADMINISTRATIVA' => 'gestion_administrativa',
    'GESTION FINANCIERA' => 'gestion_financiera',
    'GESTION DOCUMENTAL' => 'gestion_documental',
    'GESTION TIC' => 'gestion_tic',
    'SEGURIDAD Y SALUD EN EL TRABAJO' => 'sst',
    'GESTION JURIDICA' => 'gestion_juridica',
    'GESTION PLANEACION Y PROGRAMACION' => 'gestion_planeacion_programacion',
    // El archivo FO-GI-02 usa "Comercial" a secas.
    'COMERCIAL' => 'comercial_servicios_conexos',
];

const TIPOS = [
    'DOCUMENTO GENERAL' => 'documento_general',
    'PROCEDIMIENTO' => 'procedimiento',
    'FORMATO' => 'formato',
    'CARACTERIZACION' => 'caracterizacion',
    'INSTRUCTIVO' => 'instructivo',
    'PROGRAMA' => 'programa',
    'MANUAL' => 'manual',
    'REGLAMENTO' => 'reglamento',
    'POLITICA' => 'politica',
    'INDICADOR DE GESTION' => 'indicador_gestion',
    'PROTOCOLO' => 'protocolo',
    'PERFIL DE CARGO' => 'perfil_cargo',
    'FORMULARIO' => 'formulario',
    'PLAN' => 'plan',
    'MATRIZ' => 'matriz',
];

const ORIGENES = ['INTERNO' => 'interno', 'EXTERNO' => 'externo'];

/**
 * Estado del documento. El catálogo solo tiene elaboracion/revision/aprobado.
 * "Realizado" se homologa a aprobado; "Modificación" a revisión.
 * "Eliminado" no tiene equivalente: se marca is_active = 0.
 */
const ESTADOS_DOC = [
    'ELABORACION' => 'elaboracion',
    'REVISION' => 'revision',
    'APROBADO' => 'aprobado',
    'APROBACION' => 'aprobado',
    'REALIZADO' => 'aprobado',
    'MODIFICACION' => 'revision',
    'ELIMINADO' => null, // se resuelve a aprobado + is_active = 0
];

const ESTADOS_ACT = [
    'PENDIENTE' => 'pendiente',
    'EN PROCESO' => 'en_proceso',
    'ACTUALIZADA' => 'actualizada',
];

const ALMACEN = [
    'DIGITAL' => 'digital',
    'IMPRESO' => 'impreso',
    'DIGITAL E IMPRESO' => 'digital_impreso',
];

/** Proceso -> área de visibilidad (mapa aprobado por el usuario). */
const PROCESO_AREA = [
    'gestion_gerencial' => 'gerencia',
    'gestion_integral_servicio_cliente' => 'calidad',
    'gestion_operativa' => 'operaciones',
    'central_monitoreo' => 'operaciones',
    'comercial_servicios_conexos' => 'comercial',
    'gestion_humana' => 'gestion_humana',
    'gestion_administrativa' => 'compras',
    'gestion_financiera' => 'admin_financiero',
    'gestion_documental' => 'calidad',
    'gestion_tic' => 'tic',
    'sst' => 'gestion_humana',
    'gestion_juridica' => 'juridico',
    'gestion_planeacion_programacion' => 'programacion',
];

/** Prefijo del código -> clave de tipo (solo se usa si la celda viene vacía). */
const PREFIJO_TIPO = [
    'FO' => 'formato',
    'FT' => 'formato',
    'MT' => 'matriz',
    'IN' => 'instructivo',
    'PC' => 'perfil_cargo',
    'CA' => 'caracterizacion',
    'PR' => 'procedimiento',
    'MA' => 'manual',
    'DG' => 'documento_general',
    'PO' => 'politica',
    'PG' => 'programa',
    'PL' => 'plan',
    'PT' => 'protocolo',
    'RG' => 'reglamento',
    'GF' => 'formato',
    'COM' => 'formato',
    'GAF' => 'formato',
    'FOR' => 'formulario',
    'E' => 'manual',
    'F' => 'formulario',
    'GI' => 'formato',
    'SUS' => 'formulario',
    'GR' => 'formulario',
    '8802' => 'formulario',
];

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** Normaliza texto para comparar contra catálogos: mayúsculas, sin tildes. */
function norm(?string $s): string
{
    if ($s === null) {
        return '';
    }
    $s = mb_strtoupper(trim($s));
    $s = strtr($s, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U']);

    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9 ]+/u', ' ', $s)));
}

/** Texto libre listo para guardar: MAYÚSCULAS UTF-8, espacios colapsados. */
function upperText(?string $s): ?string
{
    if ($s === null) {
        return null;
    }
    $s = trim(preg_replace('/\s+/u', ' ', $s));

    return $s === '' ? null : mb_strtoupper($s, 'UTF-8');
}

/** Valor SQL escapado. */
function sqlv(?string $v): string
{
    if ($v === null || trim($v) === '') {
        return 'NULL';
    }

    return "'".str_replace(['\\', "'", "\r", "\n"], ['\\\\', "''", ' ', ' '], trim($v))."'";
}

/** Cuántos campos relevantes vienen informados (para elegir el mejor duplicado). */
function score(array $r): int
{
    $n = 0;
    foreach (['tipo', 'origen', 'estado_doc', 'estado_act', 'almacen', 'version', 'fecha', 'retencion', 'disposicion', 'proceso'] as $c) {
        if (($r[$c] ?? null) !== null && $r[$c] !== '') {
            $n++;
        }
    }

    return $n;
}

// ---------------------------------------------------------------------------
// 1. Agrupar por código
// ---------------------------------------------------------------------------
$grupos = [];
$sinCodigo = [];
foreach ($rows as $r) {
    if ($r['codigo'] === null) {
        $sinCodigo[] = $r;

        continue;
    }
    $grupos[$r['codigo']][] = $r;
}

$finales = [];
$conflictos = [];
$fusionados = [];
$descartados = [];

foreach ($grupos as $code => $g) {
    if (count($g) === 1) {
        $finales[$code] = $g[0];

        continue;
    }

    // ¿Está en ambos archivos? -> fusión de campos complementarios.
    $archivos = array_unique(array_column($g, 'archivo'));
    if (count($archivos) === 2) {
        $deGi01 = array_values(array_filter($g, fn ($x) => $x['archivo'] === 'FO-GI-01'));
        $deGi02 = array_values(array_filter($g, fn ($x) => $x['archivo'] === 'FO-GI-02'));
        $base = $deGi01[0];
        $otro = $deGi02[0];

        // Metadatos del documento desde FO-GI-01; del registro desde FO-GI-02.
        foreach (['estado_act', 'retencion', 'disposicion'] as $c) {
            if (($base[$c] ?? '') === '' && ($otro[$c] ?? '') !== '') {
                $base[$c] = $otro[$c];
            }
        }
        // Almacenamiento: si discrepan y ambos existen, el documento vive en ambos soportes.
        $a1 = norm($base['almacen'] ?? '');
        $a2 = norm($otro['almacen'] ?? '');
        if ($a1 !== '' && $a2 !== '' && $a1 !== $a2) {
            $base['almacen'] = 'Digital e impreso';
        } elseif ($a1 === '' && $a2 !== '') {
            $base['almacen'] = $otro['almacen'];
        }
        $base['fusionado'] = true;
        $finales[$code] = $base;
        $fusionados[$code] = $g;

        continue;
    }

    // Mismo archivo: elegir el de más datos; si los nombres difieren, es conflicto real.
    usort($g, fn ($a, $b) => score($b) <=> score($a));
    $elegido = $g[0];
    $nombres = array_unique(array_map(fn ($x) => norm($x['nombre']), $g));
    if (count($nombres) > 1) {
        $conflictos[$code] = $g;
    } else {
        $descartados[$code] = array_slice($g, 1);
    }
    $finales[$code] = $elegido;
}

ksort($finales);

// Códigos que YA existen en quality_documents: no se insertan (evita duplicar registros
// con archivo adjunto propio). Se reportan para que el usuario decida si los reemplaza.
const EXISTENTES_EN_BD = ['FO-GF-05'];
$excluidos = [];
foreach (EXISTENTES_EN_BD as $code) {
    if (isset($finales[$code])) {
        $excluidos[$code] = $finales[$code];
        unset($finales[$code]);
    }
}

// ---------------------------------------------------------------------------
// 2. Construir registros listos para quality_documents
// ---------------------------------------------------------------------------
$registros = [];
$avisos = ['proceso' => [], 'tipo' => [], 'estado_doc' => [], 'estado_act' => [], 'almacen' => []];

foreach ($finales as $code => $r) {
    // Proceso
    $procKey = PROCESOS[norm($r['proceso'] ?? '')] ?? null;
    if ($procKey === null && ($r['proceso'] ?? '') !== '') {
        $avisos['proceso'][$r['proceso']] = ($avisos['proceso'][$r['proceso']] ?? 0) + 1;
    }

    // Tipo: de la celda; si viene vacío, se infiere del prefijo del código.
    $tipoKey = TIPOS[norm($r['tipo'] ?? '')] ?? null;
    if ($tipoKey === null) {
        $pref = explode('-', strtoupper($code))[0];
        $tipoKey = PREFIJO_TIPO[$pref] ?? null;
        if ($tipoKey === null) {
            $avisos['tipo'][$r['tipo'] ?? '(vacío) '.$code] = ($avisos['tipo'][$r['tipo'] ?? '(vacío) '.$code] ?? 0) + 1;
        }
    }

    // Origen: por defecto interno (FO-GI-02 no trae columna).
    $origenKey = ORIGENES[norm($r['origen'] ?? '')] ?? 'interno';

    // Estado del documento
    $estadoNorm = norm($r['estado_doc'] ?? '');
    $docStatus = ESTADOS_DOC[$estadoNorm] ?? null;
    $esEliminado = ($estadoNorm === 'ELIMINADO');
    if ($docStatus === null && ! $esEliminado) {
        $avisos['estado_doc'][$r['estado_doc'] ?? '(vacío)'] = ($avisos['estado_doc'][$r['estado_doc'] ?? '(vacío)'] ?? 0) + 1;
    }
    if ($esEliminado) {
        $docStatus = 'aprobado';
    }

    // Estado de la actividad (solo FO-GI-02)
    $actStatus = ESTADOS_ACT[norm($r['estado_act'] ?? '')] ?? null;
    if ($actStatus === null && ($r['estado_act'] ?? '') !== '') {
        $avisos['estado_act'][$r['estado_act']] = ($avisos['estado_act'][$r['estado_act']] ?? 0) + 1;
    }

    // Almacenamiento
    $almKey = ALMACEN[norm($r['almacen'] ?? '')] ?? null;
    if ($almKey === null && ($r['almacen'] ?? '') !== '') {
        $avisos['almacen'][$r['almacen']] = ($avisos['almacen'][$r['almacen']] ?? 0) + 1;
    }

    $registros[] = [
        'code' => $code,
        'title' => upperText($r['nombre'] ?? $code),
        'process_key' => $procKey,
        'document_type' => $tipoKey,
        'origin' => $origenKey,
        'document_status' => $docStatus,
        'activity_status' => $actStatus,
        'storage_type' => $almKey,
        'current_version' => ($r['version'] ?? '') !== '' ? trim((string) $r['version']) : null,
        'last_updated_at' => $r['fecha'] ?? null,
        'retention_period' => upperText($r['retencion'] ?? ''),
        'final_disposition' => upperText($r['disposicion'] ?? ''),
        'is_active' => $esEliminado ? 0 : 1,
        'area' => $procKey !== null ? (PROCESO_AREA[$procKey] ?? null) : null,
        'archivo' => $r['archivo'],
        'hoja' => $r['hoja'],
        'fila' => $r['fila'],
    ];
}

// ---------------------------------------------------------------------------
// 3. Escribir los SQL
// ---------------------------------------------------------------------------
$hoy = date('Y-m-d');

// --- 03: staging crudo ---
$sql3 = [];
$sql3[] = '-- 03 · Datos crudos de los dos xlsx en la tabla de paso.';
$sql3[] = '-- Generado '.date('Y-m-d H:i').' · '.count($rows).' filas.';
$sql3[] = '-- OJO: esta carga asume tmp_listado_maestro VACÍA (recién creada en 03-staging.sql).';
$sql3[] = '-- Si necesitas recargarla, avisa antes de vaciarla: no se incluye limpieza automática.';
$sql3[] = '';
foreach (array_chunk($rows, 100) as $chunk) {
    $sql3[] = 'INSERT INTO tmp_listado_maestro';
    $sql3[] = '  (archivo, hoja, fila_origen, codigo, nombre, texto_crudo, proceso, tipo, origen,';
    $sql3[] = '   estado_doc, estado_act, almacenamiento, version, fecha_actualiza, retencion, disposicion)';
    $sql3[] = 'VALUES';
    $vals = [];
    foreach ($chunk as $row) {
        $vals[] = sprintf('  (%s, %s, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)',
            sqlv($row['archivo']), sqlv($row['hoja']), $row['fila'], sqlv($row['codigo']),
            sqlv($row['nombre']), sqlv($row['texto_crudo']), sqlv($row['proceso']), sqlv($row['tipo']),
            sqlv($row['origen']), sqlv($row['estado_doc']), sqlv($row['estado_act']), sqlv($row['almacen']),
            sqlv($row['version']), sqlv($row['fecha']), sqlv($row['retencion']), sqlv($row['disposicion']));
    }
    $sql3[] = implode(",\n", $vals).';';
    $sql3[] = '';
}
file_put_contents(__DIR__.'/03-staging-datos.sql', implode("\n", $sql3));

// --- 05: carga final ---
$sql5 = [];
$sql5[] = '-- 05 · Carga final en quality_documents ('.count($registros).' registros únicos).';
$sql5[] = '-- Generado '.date('Y-m-d H:i').'. Requiere haber ejecutado 02 y 03.';
$sql5[] = '-- uploaded_by se toma de @uploaded_by (ver 05a).';
$sql5[] = '';
$sql5[] = '-- 05a · Usuario autor de la carga.';
$sql5[] = "-- SET @uploaded_by = (SELECT id FROM users WHERE email = 'CORREO@SJSP.COM.CO' LIMIT 1);";
$sql5[] = '-- SELECT @uploaded_by;   -- debe devolver un id, no NULL';
$sql5[] = '';
$sql5[] = '-- 05b · Ejecuta ANTES 06-precontrol.sql. Debe devolver 0 filas.';
$sql5[] = '--        El registro FO-GF-05 se excluyó a propósito: ya existe con archivo adjunto propio.';
$sql5[] = '';
$sql5[] = 'START TRANSACTION;';
$sql5[] = '';

foreach (array_chunk($registros, 50) as $chunk) {
    $sql5[] = 'INSERT INTO quality_documents';
    $sql5[] = '  (title, code, process_key, document_type, origin, document_status, activity_status,';
    $sql5[] = '   storage_type, current_version, last_updated_at, retention_period, final_disposition,';
    $sql5[] = '   type, is_active, uploaded_by, created_at, updated_at)';
    $sql5[] = 'VALUES';
    $vals = [];
    foreach ($chunk as $g) {
        $vals[] = sprintf('  (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, @uploaded_by, NOW(), NOW())',
            sqlv($g['title']), sqlv($g['code']), sqlv($g['process_key']), sqlv($g['document_type']),
            sqlv($g['origin']), sqlv($g['document_status']), sqlv($g['activity_status']),
            sqlv($g['storage_type']), sqlv($g['current_version']),
            $g['last_updated_at'] ? sqlv($g['last_updated_at']) : 'NULL',
            sqlv($g['retention_period']), sqlv($g['final_disposition']),
            "'file'", $g['is_active']);
    }
    $sql5[] = implode(",\n", $vals).';';
    $sql5[] = '';
}

// Áreas: un INSERT por área distinta, uniendo por código.
$porArea = [];
foreach ($registros as $g) {
    if ($g['area'] !== null && $g['code'] !== null) {
        $porArea[$g['area']][] = $g['code'];
    }
}
$sql5[] = '-- 05b · Áreas con acceso (una fila por documento y área).';
ksort($porArea);
foreach ($porArea as $area => $codes) {
    $sql5[] = "-- {$area}";
    foreach (array_chunk($codes, 200) as $chunk) {
        $in = implode(', ', array_map(fn ($c) => sqlv($c), $chunk));
        $sql5[] = 'INSERT INTO quality_document_areas (quality_document_id, area_key, created_at, updated_at)';
        $sql5[] = 'SELECT q.id, '.sqlv($area).', NOW(), NOW() FROM quality_documents q';
        $sql5[] = "WHERE q.code IN ({$in})";
        $sql5[] = '  AND NOT EXISTS (SELECT 1 FROM quality_document_areas a';
        $sql5[] = '                  WHERE a.quality_document_id = q.id AND a.area_key = '.sqlv($area).');';
        $sql5[] = '';
    }
}
$sql5[] = 'COMMIT;';
file_put_contents(__DIR__.'/05-carga.sql', implode("\n", $sql5));

// --- 06: verificación ---
$sql6 = <<<'SQL'
-- 06 · Verificación posterior a la carga.

-- 06a · Totales
SELECT COUNT(*) AS total_documentos,
       SUM(is_active = 1) AS activos,
       SUM(is_active = 0) AS inactivos
FROM quality_documents;

-- 06b · Distribución por proceso y tipo
SELECT COALESCE(process_key, '(sin proceso)') AS proceso, COUNT(*) AS n
FROM quality_documents GROUP BY process_key ORDER BY n DESC;

SELECT COALESCE(document_type, '(sin tipo)') AS tipo, COUNT(*) AS n
FROM quality_documents GROUP BY document_type ORDER BY n DESC;

-- 06c · Campos de catálogo nulos (deben ser 0 salvo los documentados)
SELECT
  SUM(process_key IS NULL)     AS sin_proceso,
  SUM(document_type IS NULL)   AS sin_tipo,
  SUM(origin IS NULL)          AS sin_origen,
  SUM(document_status IS NULL) AS sin_estado_doc,
  SUM(activity_status IS NULL) AS sin_estado_act,
  SUM(storage_type IS NULL)    AS sin_almacenamiento
FROM quality_documents;

-- 06d · Documentos sin área asignada (no aparecen en ninguna biblioteca)
SELECT q.code, q.title FROM quality_documents q
WHERE NOT EXISTS (SELECT 1 FROM quality_document_areas a WHERE a.quality_document_id = q.id)
ORDER BY q.code;

-- 06e · Áreas asignadas
SELECT a.area_key, COUNT(*) AS documentos
FROM quality_document_areas a
GROUP BY a.area_key ORDER BY documentos DESC;

-- 06f · Códigos duplicados en la base (debe devolver 0 filas)
SELECT code, COUNT(*) c FROM quality_documents GROUP BY code HAVING c > 1;
SQL;
file_put_contents(__DIR__.'/06-verificacion.sql', $sql6);

// --- 06-precontrol: códigos que ya existen en BD ---
$sqlPre = [];
$sqlPre[] = '-- 06-precontrol · Ejecutar ANTES de 05-carga.sql.';
$sqlPre[] = '-- Si devuelve filas, NO ejecutes la carga: hay códigos ya presentes en la base.';
$sqlPre[] = '';
$sqlPre[] = 'SELECT code, title, type, is_active FROM quality_documents';
$sqlPre[] = 'WHERE code IN (';
$todos = array_column($registros, 'code');
$lineas = [];
foreach (array_chunk($todos, 8) as $chunk) {
    $lineas[] = '  '.implode(', ', array_map(fn ($c) => sqlv($c), $chunk));
}
$sqlPre[] = implode(",\n", $lineas);
$sqlPre[] = ')';
$sqlPre[] = 'ORDER BY code;';
$sqlPre[] = '';
$sqlPre[] = '-- Esperado: 0 filas.';
file_put_contents(__DIR__.'/06-precontrol.sql', implode("\n", $sqlPre));

// ---------------------------------------------------------------------------
// 4. Reporte a consola
// ---------------------------------------------------------------------------
echo '=== RESUMEN DEL ETL ===', PHP_EOL;
echo 'Filas crudas:        ', count($rows), PHP_EOL;
echo 'Con código:          ', count($rows) - count($sinCodigo), PHP_EOL;
echo 'Sin código:          ', count($sinCodigo), ' (no se cargan)', PHP_EOL;
echo 'Códigos únicos:      ', count($finales), PHP_EOL;
echo '  fusionados GI01+02:', count($fusionados), PHP_EOL;
echo '  duplicados exactos descartados: ', array_sum(array_map(fn ($g) => count($g) - 1, $descartados)), PHP_EOL;
echo '  conflictos reales: ', count($conflictos), PHP_EOL;
echo '  excluidos (ya existen en BD): ', count($excluidos), PHP_EOL;
echo 'Registros a insertar:', count($registros), PHP_EOL, PHP_EOL;

if ($excluidos !== []) {
    echo '=== EXCLUIDOS: YA EXISTEN EN quality_documents ===', PHP_EOL;
    foreach ($excluidos as $code => $r) {
        printf("  %-12s %s\n      origen: %s / %s R%d\n", $code, mb_substr((string) $r['nombre'], 0, 60),
            $r['archivo'], trim($r['hoja']), $r['fila']);
    }
    echo '  -> No se insertan para no duplicar el registro con archivo adjunto.', PHP_EOL;
    echo PHP_EOL;
}

echo '=== AVISOS DE CATALOGO ===', PHP_EOL;
foreach ($avisos as $cat => $vals) {
    if ($vals === []) {
        echo '  ', $cat, ': OK', PHP_EOL;

        continue;
    }
    echo '  ', $cat, ':', PHP_EOL;
    arsort($vals);
    foreach ($vals as $v => $n) {
        echo '      ', str_pad((string) $n, 5, ' ', STR_PAD_LEFT), '  [', $v, ']', PHP_EOL;
    }
}

echo PHP_EOL, '=== FUSIONADOS (GI-01 + GI-02) ===', PHP_EOL;
foreach ($fusionados as $code => $g) {
    $f = $finales[$code];
    printf("  %-12s tipo=%-16s origen=%-8s edoc=%-11s eact=%-12s alm=%-15s ret=%-10s disp=%s\n",
        $code, $f['tipo'] ?: '-', $f['origen'] ?: '-', $f['estado_doc'] ?: '-',
        $f['estado_act'] ?: '-', $f['almacen'] ?: '-', $f['retencion'] ?: '-', $f['disposicion'] ?: '-');
}

echo PHP_EOL, '=== CONFLICTOS (mismo código, documento distinto) ===', PHP_EOL;
foreach ($conflictos as $code => $g) {
    echo '  ', $code, ' x', count($g), PHP_EOL;
    foreach ($g as $x) {
        printf("      %-9s %-24s R%-4d %s\n", $x['archivo'], mb_substr(trim($x['hoja']), 0, 24), $x['fila'],
            mb_substr((string) $x['nombre'], 0, 64));
    }
    echo '      -> se carga: ', mb_substr($finales[$code]['nombre'], 0, 64), PHP_EOL, PHP_EOL;
}

echo '=== SIN CÓDIGO (no se cargan) ===', PHP_EOL;
foreach ($sinCodigo as $r) {
    printf("  %-9s %-24s R%-4d %s\n", $r['archivo'], mb_substr(trim($r['hoja']), 0, 24), $r['fila'],
        mb_substr((string) $r['texto_crudo'], 0, 62));
}

echo PHP_EOL, '=== DISTRIBUCIÓN POR ÁREA ===', PHP_EOL;
$cnt = [];
foreach ($registros as $g) {
    $k = $g['area'] ?? '(sin área)';
    $cnt[$k] = ($cnt[$k] ?? 0) + 1;
}
arsort($cnt);
foreach ($cnt as $k => $n) {
    printf("  %-32s %4d\n", $k, $n);
}

echo PHP_EOL, 'Archivos generados:', PHP_EOL;
echo '  03-staging-datos.sql', PHP_EOL, '  05-carga.sql', PHP_EOL, '  06-verificacion.sql', PHP_EOL;
