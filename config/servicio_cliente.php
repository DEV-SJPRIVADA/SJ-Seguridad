<?php

return [
    'cliente_interno_nombre' => 'SJSEGURIDAD',

    'plazo_dias_habiles' => 10,

    'eficacia' => [
        'abierto' => 'Abierto',
        'en_proceso' => 'En proceso',
        'cerrado' => 'Cerrado',
    ],

    /*
    | Tipos de cliente del caso. `interno` y `usuario` comparten el mismo efecto:
    | el nombre del cliente queda fijo en SJSEGURIDAD y sin vínculo comercial.
    */
    'tipos_cliente' => [
        'interno' => 'Interno',
        'usuario' => 'Usuario',
        'externo' => 'Externo',
    ],

    'recurrencia' => [
        'mes' => 'Mes',
        'trimestre' => 'Trimestre',
        'semestre' => 'Semestre',
        'anio' => 'Año',
    ],

    'export' => [
        'max_rows' => 10000,
    ],

    /*
    | Secuencia del consecutivo FO-GI-22.
    | `inicial` es el primer folio que asigna el sistema en una base sin casos.
    */
    'consecutivo' => [
        'inicial' => 856,
    ],

    /*
    | Carga masiva FO-GI-22: solo altas de casos desde Excel/CSV.
    |
    | `cliente_sin_matriz`: permite la carga inicial histórica. Un cliente externo
    | que no exista en la matriz comercial entra al caso sin vínculo
    | (`commercial_client_id` nulo) y se conserva el nombre del Excel.
    | Al conciliar la matriz, ponerlo en `false` para volver al modo estricto.
    */
    'import' => [
        'max_rows' => 2000,
        'cliente_sin_matriz' => true,
    ],

    /*
    | Adjuntos del caso FO-GI-22. Varios por envío; el tope es por lote, no histórico.
    */
    'adjuntos' => [
        'max_files_per_upload' => 10,
        'max_kilobytes' => 10240,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        'disk' => 'local',
        'directory' => 'servicio-cliente/fo-gi-22',
    ],
];
