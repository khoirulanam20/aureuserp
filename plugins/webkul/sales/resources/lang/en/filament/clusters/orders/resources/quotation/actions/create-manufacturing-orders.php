<?php

return [
    'title' => 'Create Manufacturing Orders',

    'modal' => [
        'heading'     => 'Create Manufacturing Orders',
        'description' => 'A draft manufacturing order will be created for each product that has a bill of material and no manufacturing order yet.',
    ],

    'notification' => [
        'created' => [
            'title' => ':count manufacturing order(s) created',
        ],

        'nothing-created' => [
            'title' => 'No manufacturing order created',
        ],

        'skipped' => 'Skipped (no bill of material): :products',
    ],
];
