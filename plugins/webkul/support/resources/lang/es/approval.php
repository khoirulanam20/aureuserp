<?php

return [
    'section'       => 'Aprobación',
    'waiting'       => 'En espera: :level (:current/:total)',
    'not-your-turn' => 'Este documento no espera su aprobación.',
    'still-waiting' => 'Este documento aún espera aprobación.',

    'chatter' => [
        'requested' => 'Aprobación solicitada: :level',
        'approved'  => 'Aprobado en el nivel :level.',
        'rejected'  => 'Rechazado en el nivel :level. Motivo: :reason',
    ],

    'actions' => [
        'approve' => [
            'label'        => 'Aprobar',
            'notification' => 'Aprobado',
        ],

        'reject' => [
            'label'        => 'Rechazar',
            'description'  => 'El documento vuelve a borrador para corregirlo y enviarlo de nuevo.',
            'reason'       => 'Motivo',
            'notification' => 'Documento rechazado',
        ],
    ],

    'levels' => [
        'label'       => 'Niveles de aprobación',
        'helper-text' => 'Los niveles aprueban uno tras otro, de arriba abajo.',
        'add'         => 'Añadir nivel',

        'fields' => [
            'name'                   => 'Nivel',
            'approvers'              => 'Aprobadores',
            'approvers-helper-text'  => 'Basta con uno de ellos. Solo se muestran usuarios con acceso global o de grupo.',
            'min-amount'             => 'Importe mínimo',
            'min-amount-helper-text' => 'En la moneda de la empresa. Los documentos por debajo omiten este nivel.',
        ],
    ],
];
