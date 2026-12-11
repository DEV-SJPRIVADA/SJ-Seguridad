<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Catálogos fijos MT-GH-04 (V1 — sin pantallas de administración)
    |--------------------------------------------------------------------------
    |
    | Valores canónicos = labels mostrados en UI / Excel.
    |
    | @var array<string, list<string>>
    */
    'catalogos' => [
        'vacaciones_novedad' => [
            'VACACIONES DISF',
            'VACACIONES COMP',
        ],
        'incapacidades_tipo' => [
            'EG',
            'ACC/TRANS',
            'ARL',
            'LP',
            'LM',
        ],
        'retiros_motivo' => [
            'RENUNCIA',
            'SIN JUSTA CAUSA',
            'CON JUSTA CAUSA',
            'TERMINACION DE CONTRATO',
            'FALLECIMIENTO',
            'PERIODO DE PRUEBA',
        ],
        'permisos_novedad' => [
            'LICENCIAS NO REMUN / AUSENCIAS',
            'SANCIONES',
            'PERMISOS REMUNERADOS',
            'DIA DE LA FAMILIA',
            'MATRIMONIO',
            'LUTO',
        ],
    ],

    'retiros_novedad_default' => 'RETIRO',

    /*
    | Carga masiva de la hoja Permisos (Excel).
    |
    | Modo append: solo inserta filas nuevas. Un duplicado (cédula + fecha inicio +
    | novedad ya registrados) se omite y se reporta; nunca actualiza ni borra.
    | Los cruces con otras hojas exigen confirmación explícita antes de guardar.
    */
    'permisos_import' => [
        // Etiqueta visible (fila 1). La comparación ignora tildes y mayúsculas.
        'columns' => [
            'document_number' => 'CÉDULA',
            'employee_name' => 'NOMBRE',
            'tipo' => 'TIPO',
            'cargo' => 'CARGO',
            'novedad' => 'NOVEDAD',
            'dias_novedad' => 'DÍAS',
            'fecha_inicio' => 'FECHA INICIO',
            'fecha_fin' => 'FECHA FIN',
            'marca_gh' => 'MARCA GH',
        ],
        'required_columns' => ['document_number', 'novedad', 'fecha_inicio'],
        // Tope de filas por archivo: cada fila se audita individualmente.
        'max_rows' => 1000,
        'max_kilobytes' => 10240,
    ],

    /*
    | Adjuntos de la hoja Incapacidades (disco privado; consulta vía ruta autenticada).
    | Se pueden ir sumando lotes; el tope es por envío, no un máximo histórico.
    */
    'incapacidades_adjuntos' => [
        'max_files_per_upload' => 10,
        'max_kilobytes' => 10240,
        'mimes' => ['pdf', 'jpg', 'jpeg'],
        'disk' => 'local',
        'directory' => 'reportes-novedades/incapacidades',
    ],
];
