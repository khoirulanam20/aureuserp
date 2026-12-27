<?php

return [
    'title' => 'Confirmer',

    'notification' => [
        'confirmed' => [
            'title' => 'Devis confirmé',
            'body'  => 'Le devis a été confirmé et converti en commande avec succès.',
        ],

        'to-approve' => [
            'title' => 'Devis envoyé pour approbation',
            'body'  => 'Le devis est en attente d\'approbation et n\'est pas encore une commande client.',
        ],

        'error' => [
            'title' => 'Erreur',
            'body'  => 'Une erreur s\'est produite lors de la confirmation du devis.',
        ],
    ],
];
