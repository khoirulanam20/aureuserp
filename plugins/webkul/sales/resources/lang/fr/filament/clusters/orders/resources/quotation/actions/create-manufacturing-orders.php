<?php

return [
    'title' => 'Créer des ordres de fabrication',

    'modal' => [
        'heading'     => 'Créer des ordres de fabrication',
        'description' => 'Un ordre de fabrication brouillon sera créé pour chaque produit ayant une nomenclature et pas encore d\'ordre de fabrication.',
    ],

    'notification' => [
        'created' => [
            'title' => ':count ordre(s) de fabrication créé(s)',
        ],

        'nothing-created' => [
            'title' => 'Aucun ordre de fabrication créé',
        ],

        'skipped' => 'Ignorés (sans nomenclature) : :products',
    ],
];
