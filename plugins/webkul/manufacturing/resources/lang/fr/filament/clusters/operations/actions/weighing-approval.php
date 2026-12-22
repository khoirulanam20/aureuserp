<?php

return [
    'pending'      => 'En attente',
    'approved'     => 'Approuvé',
    'approved-by'  => 'Approuvé par :name le :date',
    'notification' => 'Approbation de pesée mise à jour',

    'approve' => [
        'heading'     => 'Approuver la pesée en tant que :role ?',
        'description' => 'Vous signez les chiffres enregistrés de Quantité, À consommer et sous-produits. Les modifications non enregistrées sont abandonnées.',
        'submit'      => 'Approuver',
    ],

    'unsaved' => [
        'title' => 'Enregistrez d\'abord vos modifications',
        'body'  => 'Les chiffres de pesée à l\'écran ne sont pas encore enregistrés. Enregistrez-les avant d\'approuver.',
    ],

    'revoke' => [
        'heading'     => 'Rouvrir l\'approbation :role ?',
        'description' => 'Les champs de pesée sont de nouveau modifiables jusqu\'à ce que les deux superviseurs approuvent.',
        'submit'      => 'Rouvrir l\'approbation',
    ],
];
