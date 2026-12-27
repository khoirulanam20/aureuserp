<?php

return [
    'title' => 'Gérer les commandes',

    'form' => [
        'enable-order-approval'                    => 'Approbation des bons de commande',
        'enable-order-approval-helper-text'        => 'Demander aux responsables d\'approuver les commandes au-delà d\'un montant minimum',
        'min-amount'                               => 'Montant minimum',
        'approval-levels-helper-text'              => 'Les niveaux approuvent l\'un après l\'autre, de haut en bas. Sans niveau, tout responsable approuve les commandes au-delà du montant minimum.',
        'enable-lock-confirmed-orders'             => 'Verrouiller les commandes confirmées',
        'enable-lock-confirmed-orders-helper-text' => 'Verrouiller automatiquement les commandes confirmées pour empêcher leur modification',
        'enable-purchase-agreements'               => 'Accords d\'achat',
        'enable-purchase-agreements-helper-text'   => 'Gérer les commandes ouvertes et les modèles d\'achat',
    ],
];
