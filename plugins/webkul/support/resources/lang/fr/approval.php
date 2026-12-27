<?php

return [
    'section'       => 'Approbation',
    'waiting'       => 'En attente : :level (:current/:total)',
    'not-your-turn' => 'Ce document n\'attend pas votre approbation.',
    'still-waiting' => 'Ce document est toujours en attente d\'approbation.',

    'chatter' => [
        'requested' => 'Approbation demandée : :level',
        'approved'  => 'Approuvé au niveau :level.',
        'rejected'  => 'Rejeté au niveau :level. Motif : :reason',
    ],

    'actions' => [
        'approve' => [
            'label'        => 'Approuver',
            'notification' => 'Approuvé',
        ],

        'reject' => [
            'label'        => 'Rejeter',
            'description'  => 'Le document repasse en brouillon pour être corrigé et soumis à nouveau.',
            'reason'       => 'Motif',
            'notification' => 'Document rejeté',
        ],
    ],

    'levels' => [
        'label'       => 'Niveaux d\'approbation',
        'helper-text' => 'Les niveaux approuvent l\'un après l\'autre, de haut en bas.',
        'add'         => 'Ajouter un niveau',

        'fields' => [
            'name'                   => 'Niveau',
            'approvers'              => 'Approbateurs',
            'approvers-helper-text'  => 'Un seul suffit. Seuls les utilisateurs ayant un accès global ou de groupe sont listés.',
            'min-amount'             => 'Montant minimum',
            'min-amount-helper-text' => 'Dans la devise de la société. Les documents en dessous sautent ce niveau.',
        ],
    ],
];
