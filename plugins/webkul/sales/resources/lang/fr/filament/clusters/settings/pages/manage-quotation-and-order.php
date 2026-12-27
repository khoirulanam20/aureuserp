<?php

return [
    'title' => 'Gérer les devis et commandes',

    'breadcrumb' => 'Gérer les devis et commandes',

    'navigation' => [
        'title' => 'Gérer les devis et commandes',
    ],

    'form' => [
        'fields' => [
            'validity-suffix'         => 'jours',
            'validity'                => 'Validité par défaut du devis',
            'validity-help'           => 'Le nombre de jours par défaut pendant lesquels un devis est valide.',
            'lock-confirm-sales'      => 'Verrouiller après confirmation des ventes',
            'lock-confirm-sales-help' => 'Si activé, la commande client sera verrouillée après confirmation.',
            'order-approval'          => 'Approbation des commandes client',
            'order-approval-help'     => 'Les devis doivent être approuvés, niveau par niveau, avant de devenir des commandes client',
        ],
    ],
];
