<?php

return [
    'enabled' => env('AUDIT_ENABLED', true),
    // Politica de proyecto — sync permanente; no activar cola en Hostinger compartido.
    'queue' => env('AUDIT_QUEUE', false),
    'connection' => env('AUDIT_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
    'retention_months' => (int) env('AUDIT_RETENTION_MONTHS', 24),
    'max_json_bytes' => 65536,
    'default_date_range_days' => 30,
    'filter_lookback_days' => 90,

    'modules' => [
        'indicadores' => [
            'label' => 'Indicadores',
            'area' => 'operaciones',
        ],
        'admin' => [
            'label' => 'Administracion',
            'area' => null,
        ],
        'requisitions' => [
            'label' => 'Requisiciones',
            'area' => 'gestion_humana',
        ],
        'commercial' => [
            'label' => 'Comercial',
            'area' => 'comercial',
        ],
        'supplies' => [
            'label' => 'Suministros',
            'area' => null,
        ],
        'purchase_requests' => [
            'label' => 'Compras',
            'area' => 'compras',
        ],
        'quality_documents' => [
            'label' => 'Documentos calidad',
            'area' => 'calidad',
        ],
        'servicio_cliente' => [
            'label' => 'Servicio al cliente',
            'area' => 'calidad',
        ],
        'mt_gi_11' => [
            'label' => 'MT-GI-11 Matrices',
            'area' => 'calidad',
        ],
        'planeacion_estrategica' => [
            'label' => 'Planeación estratégica',
            'area' => 'calidad',
        ],
        'ficha_empleados' => [
            'label' => 'Ficha empleados',
            'area' => 'gestion_humana',
        ],
        'desvinculaciones' => [
            'label' => 'Desvinculaciones',
            'area' => 'gestion_humana',
        ],
        'cursos' => [
            'label' => 'Cursos',
            'area' => 'gestion_humana',
        ],
        'formacion' => [
            'label' => 'Formación',
            'area' => 'gestion_humana',
        ],
        'mt_st_04' => [
            'label' => 'MT-ST-04',
            'area' => 'gestion_humana',
        ],
        'seleccion' => [
            'label' => 'Selección',
            'area' => 'gestion_humana',
        ],
        'cliente_interno' => [
            'label' => 'Cliente interno',
            'area' => 'gestion_humana',
        ],
        'cartas_notificacion' => [
            'label' => 'Cartas Notificación',
            'area' => 'gestion_humana',
        ],
        'acreditaciones' => [
            'label' => 'Acreditaciones',
            'area' => 'gestion_humana',
        ],
        'reportes_novedades' => [
            'label' => 'MT-GH-04 Novedades',
            'area' => 'gestion_humana',
        ],
        'development_requests' => [
            'label' => 'Solicitudes de desarrollo',
            'area' => 'tic',
        ],
        'nomina' => [
            'label' => 'Nómina',
            'area' => null,
        ],
    ],
];
