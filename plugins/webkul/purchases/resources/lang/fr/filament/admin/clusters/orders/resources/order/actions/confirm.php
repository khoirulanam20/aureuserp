<?php

return [
    'label'         => 'Confirmer la commande',
    'approve-label' => 'Approuver',

    'action' => [
        'notification' => [
            'success' => [
                'title' => 'Commande confirmée',
                'body'  => 'La commande a été confirmée avec succès.',
            ],

            'to-approve' => [
                'title' => 'Commande envoyée pour approbation',
                'body'  => 'La commande est en attente d\'approbation et n\'est pas encore un bon de commande.',
            ],

            'approved' => [
                'title' => 'Commande approuvée',
                'body'  => 'La commande a été approuvée et est maintenant un bon de commande.',
            ],
        ],
    ],
];
