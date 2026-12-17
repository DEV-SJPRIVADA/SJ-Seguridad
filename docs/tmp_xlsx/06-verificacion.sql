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