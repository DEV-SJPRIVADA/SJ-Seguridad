<?php

return [
    'modules' => [
        'requisitions' => 'Requisiciones de personal',
        'comercial' => 'Comercial',
        'purchase_requests' => 'Solicitudes de compra',
        'supplies' => 'Suministros',
        'development_requests' => 'Solicitudes de desarrollo',
        'calidad' => 'Calidad',
        'gestion_humana' => 'Gestión Humana',
    ],

    'fallback_recipient' => 'desarrollo.tic@sjsp.com.co',

    /*
    | Tipos editables en Administracion → Configuracion de notificaciones (module => slugs).
    | Excluidos aqui: autorizacion gerencia cargo nuevo, correo al solicitante por cambio de estado, etc.
    */
    'admin_configurable' => [
        'requisitions' => [
            'new_requisition',
            'requisition_additional',
        ],
        'comercial' => [
            'documentation_expiring',
            'service_contract_expiring',
        ],
        'purchase_requests' => [
            'purchase_request_approved_for_compras',
            'compras_queue_processed',
        ],
        'supplies' => [
            'supply_request_approved_for_compras',
        ],
        'development_requests' => [
            'development_request_message',
        ],
        'calidad' => [
            'mt_gi_11_solicitud_creada',
        ],
        'gestion_humana' => [
            'mt_st_04_vencimientos',
        ],
    ],
];
