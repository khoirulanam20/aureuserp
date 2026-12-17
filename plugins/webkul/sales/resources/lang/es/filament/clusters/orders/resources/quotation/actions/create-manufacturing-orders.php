<?php

return [
    'title' => 'Crear órdenes de fabricación',

    'modal' => [
        'heading'     => 'Crear órdenes de fabricación',
        'description' => 'Se creará una orden de fabricación en borrador para cada producto que tenga lista de materiales y aún no tenga orden de fabricación.',
    ],

    'notification' => [
        'created' => [
            'title' => ':count orden(es) de fabricación creada(s)',
        ],

        'nothing-created' => [
            'title' => 'No se creó ninguna orden de fabricación',
        ],

        'skipped' => 'Omitidos (sin lista de materiales): :products',
    ],
];
