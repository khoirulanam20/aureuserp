<?php

return [
    'title' => 'Gérer les opérations',

    'form' => [
        'enable-work-orders' => [
            'label'       => 'Ordres de travail',
            'helper-text' => 'Exécuter les opérations aux postes de travail désignés.',
            'link-text'   => 'Configurer les postes de travail',
        ],

        'enable-work-order-dependencies' => [
            'label'       => 'Dépendances des ordres de travail',
            'helper-text' => 'Définir l\'ordre dans lequel les ordres de travail doivent être traités. Activez cette fonctionnalité depuis l\'onglet Divers de chaque nomenclature.',
        ],

        'enable-order-approval' => [
            'label'       => 'Approbation des ordres de fabrication',
            'helper-text' => 'Les ordres de fabrication doivent être approuvés, niveau par niveau, avant d\'être confirmés. Le montant minimum est comparé au coût de production estimé',
        ],

        'enable-byproducts' => [
            'label'       => 'Sous-produits',
            'helper-text' => 'Générer des sous-produits pendant la production (A + B → C + D).',
        ],

        'max-total-loss-percent' => [
            'label'       => 'Perte totale maximale',
            'helper-text' => 'Avertit sur l\'ordre de fabrication quand la perte entre la première entrée pesée et la production dépasse ce pourcentage. L\'ordre peut toujours être enregistré.',
        ],
    ],
];
