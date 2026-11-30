<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Catálogos administrables desde Selección
    |--------------------------------------------------------------------------
    */
    'managed_catalog_types' => [
        'city',
        'position',
        'eps',
        'afp',
        'blood_type',
        'marital_status',
        'seleccion_solicitud_status',
        'ingreso_estado',
        'jefe_operativo',
    ],

    /*
    |--------------------------------------------------------------------------
    | Catálogos sin Código ni Orden en la UI
    |--------------------------------------------------------------------------
    |
    | El código técnico se genera desde el nombre al crear (y se conserva al
    | editar, porque Ingreso / Examen lo referencian). Orden: al final.
    */
    'codeless_catalog_types' => [
        'blood_type',
        'marital_status',
        'seleccion_solicitud_status',
        'ingreso_estado',
        'jefe_operativo',
    ],

    /*
    |--------------------------------------------------------------------------
    | Código canónico SOLICITUD «en proceso» (Dashboard KPI T5)
    |--------------------------------------------------------------------------
    */
    'solicitud_en_proceso_code' => 'EN_PROCESO',

    /*
    |--------------------------------------------------------------------------
    | Carga masiva de ingresos (Excel)
    |--------------------------------------------------------------------------
    |
    | Modo append: solo inserta filas nuevas, nunca borra ni actualiza ingresos
    | existentes. Los catálogos de Selección (ciudad, cargo, estado, RH y jefe
    | operativo) se crean si el valor del archivo no existe; cliente y tipo de
    | dotación deben existir previamente.
    |
    | @var array<string, mixed>
    */
    'ingreso_import' => [
        // Etiqueta visible (fila 1). La comparación ignora tildes y mayúsculas,
        // así la plantilla y el Excel de exportación son intercambiables.
        'columns' => [
            'document_number' => 'CÉDULA',
            'full_name' => 'APELLIDOS Y NOMBRE',
            'email' => 'CORREO',
            'phone' => 'TELÉFONO',
            'city' => 'CIUDAD',
            'position' => 'CARGO',
            'client' => 'CLIENTE',
            'shirt_size' => 'TALLA CAMISA',
            'pants_size' => 'TALLA PANTALÓN',
            'shoes_size' => 'TALLA ZAPATOS',
            'uniform' => 'TIPO DOTACIÓN',
            'fecha_ingreso' => 'FECHA DE INGRESO',
            'fecha_asistencia' => 'FECHA DE ASISTENCIA',
            'estado' => 'ESTADO',
            'blood_type' => 'RH',
            'reemplaza_cedula' => 'CÉDULA REEMPLAZO',
            'reemplaza_a' => 'REEMPLAZA A',
            'responsable' => 'RESPONSABLE',
            'referido' => 'REFERIDO',
            'jefe_operativo' => 'JEFE OPERATIVO',
            'observaciones' => 'OBSERVACIONES',
        ],
        'required_columns' => [
            'document_number',
            'full_name',
            'phone',
            'city',
            'position',
            'estado',
            'responsable',
        ],
        'memory_limit' => '512M',
        'time_limit' => 300,
        'chunk_size' => 200,
        'max_rows' => 5000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Seed no destructivo (upsert por catalog_type + code)
    |--------------------------------------------------------------------------
    |
    | @var array<string, list<array{code: string, name: string, sort_order: int}>>
    */
    'catalog_seed_defaults' => [
        'blood_type' => [
            ['code' => 'O+', 'name' => 'O+', 'sort_order' => 1],
            ['code' => 'O-', 'name' => 'O-', 'sort_order' => 2],
            ['code' => 'A+', 'name' => 'A+', 'sort_order' => 3],
            ['code' => 'A-', 'name' => 'A-', 'sort_order' => 4],
            ['code' => 'B+', 'name' => 'B+', 'sort_order' => 5],
            ['code' => 'B-', 'name' => 'B-', 'sort_order' => 6],
            ['code' => 'AB+', 'name' => 'AB+', 'sort_order' => 7],
            ['code' => 'AB-', 'name' => 'AB-', 'sort_order' => 8],
        ],
        'marital_status' => [
            ['code' => 'SOLTERO', 'name' => 'Soltero/a', 'sort_order' => 1],
            ['code' => 'CASADO', 'name' => 'Casado/a', 'sort_order' => 2],
            ['code' => 'UNION_LIBRE', 'name' => 'Unión libre', 'sort_order' => 3],
            ['code' => 'DIVORCIADO', 'name' => 'Divorciado/a', 'sort_order' => 4],
            ['code' => 'VIUDO', 'name' => 'Viudo/a', 'sort_order' => 5],
        ],
        'seleccion_solicitud_status' => [
            ['code' => 'CONTRATADO', 'name' => 'CONTRATADO', 'sort_order' => 1],
            ['code' => 'DXENT_OPERACIONES', 'name' => 'DXENT OPERACIONES', 'sort_order' => 2],
            ['code' => 'DXENT_SELECCION', 'name' => 'DXENT SELECCIÓN', 'sort_order' => 3],
            ['code' => 'DESISTE_DEL_PROCESO', 'name' => 'DESISTE DEL PROCESO', 'sort_order' => 4],
            ['code' => 'DXPSICOFISICO', 'name' => 'DXPSICOFÍSICO', 'sort_order' => 5],
            ['code' => 'DXANT', 'name' => 'DxANT', 'sort_order' => 6],
            ['code' => 'DXEMO_Y_PSICOFISICO', 'name' => 'DxEMO Y PSICOFÍSICO', 'sort_order' => 7],
            ['code' => 'EN_PROCESO', 'name' => 'EN PROCESO', 'sort_order' => 8],
            ['code' => 'DXPOLIGRAFIA', 'name' => 'DXPOLIGRAFÍA', 'sort_order' => 9],
            ['code' => 'DXEMO', 'name' => 'DXEMO', 'sort_order' => 10],
            ['code' => 'EN_RESERVA', 'name' => 'EN RESERVA', 'sort_order' => 11],
        ],
        'ingreso_estado' => [
            ['code' => 'EN_PROCESO', 'name' => 'EN PROCESO', 'sort_order' => 1],
            ['code' => 'CONTRATADO', 'name' => 'CONTRATADO', 'sort_order' => 2],
            ['code' => 'EN_RESERVA', 'name' => 'EN RESERVA', 'sort_order' => 3],
            ['code' => 'DESISTE_DEL_PROCESO', 'name' => 'DESISTE DEL PROCESO', 'sort_order' => 4],
            ['code' => 'NO_CONTRATADO', 'name' => 'NO CONTRATADO', 'sort_order' => 5],
        ],
    ],
];
