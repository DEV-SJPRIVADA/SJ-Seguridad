<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Columnas visibles en el listado
    |--------------------------------------------------------------------------
    |
    | Máximo de campos marcados como «mostrar en el listado». Se valida al
    | guardar la definición y se aplica al presentar el listado y el export.
    |
    */
    'max_table_fields' => 20,

    /*
    |--------------------------------------------------------------------------
    | Consulta a la Ficha del empleado
    |--------------------------------------------------------------------------
    |
    | Lista blanca de atributos que una matriz puede copiar desde la Ficha.
    | Los datos sensibles (salario, banco, cuenta, EPS, AFP) quedan fuera a
    | propósito: una matriz compartida con un área no debe exponerlos.
    |
    */
    'ficha_lookup' => [
        'attributes' => [
            'document_number' => 'Cédula',
            'full_name' => 'Nombre completo',
            'position_name' => 'Cargo',
            'work_center_name' => 'Centro de trabajo',
            'client_name' => 'Cliente',
            'hire_date' => 'Fecha de ingreso',
            'email' => 'Correo',
        ],

        // Atributos que no se fuerzan a MAYÚSCULAS al persistir.
        'preserve_case' => ['email'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Campos tipo tabla
    |--------------------------------------------------------------------------
    */
    'table' => [
        'max_rows' => 100,
        'max_columns' => 12,
    ],
];
