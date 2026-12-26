<?php

return [
    'navigation' => [
        'title' => 'Ordres de fabrication',
        'group' => 'Opérations',
    ],

    'form' => [
        'total-loss-warning' => [
            'heading' => 'Perte totale au-dessus de la limite',
        ],

        'sections' => [
            'general' => [
                'title'  => 'Général',
                'fields' => [
                    'product'                => 'Produit',
                    'customer'               => 'Client',
                    'destination-country'    => 'Pays de destination',
                    'quantity'               => 'Quantité',
                    'uom'                    => 'UDM',
                    'bill-of-material'       => 'Nomenclature',
                    'scheduled-date'         => 'Date planifiée',
                    'scheduled-end'          => 'Fin planifiée',
                    'responsible'            => 'Responsable',
                    'to-produce'             => 'À produire',
                    'to-produce-placeholder' => 'Aperçu de l\'image',
                    'uom-placeholder'        => 'UDM',
                    'process-loss'           => 'Perte du procédé',
                    'total-loss'             => 'Perte totale',
                    'output-exceeds-input'   => 'La production (:output) ne peut pas dépasser les composants consommés (:input).',
                ],
                'bill-of-material-change' => [
                    'heading'     => 'Changer la nomenclature ?',
                    'description' => 'Les composants et ordres de travail que vous avez modifiés seront remplacés par ceux de la nouvelle nomenclature.',
                    'submit'      => 'Continuer',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Composants',
                'add-action'   => 'Ajouter une ligne',
                'process-note' => 'Les composants seront générés au fur et à mesure de la construction du processus de fabrication.',
                'columns'      => [
                    'component'                       => 'Produit',
                    'from'                            => 'De',
                    'to-consume'                      => 'À consommer',
                    'to-consume-tooltip'              => 'Quantité disponible insuffisante',
                    'to-consume-not-reserved-tooltip' => 'Pas entièrement réservé : :reserved sur :required :uom réservés',
                    'quantity'                        => 'Quantité',
                    'uom'                             => 'UDM',
                    'forecast'                        => 'Prévision',
                ],
                'actions' => [
                    'create-purchase'            => 'Créer un achat',
                    'create-manufacturing-order' => [
                        'label'               => 'Créer un ordre de fabrication',
                        'description'         => 'Un ordre de fabrication en brouillon sera créé pour la quantité manquante de ce composant.',
                        'notification'        => 'Ordre de fabrication :order créé en brouillon',
                        'open'                => 'Ouvrir',
                        'no-bill-of-material' => [
                            'title' => 'Impossible de créer l’ordre de fabrication',
                            'body'  => ':product n’a pas de nomenclature. Créez-en une d’abord.',
                        ],
                    ],
                    'create-purchase' => 'Créer un achat',
                    'on-order'        => 'En commande : :quantity :uom (:orders)',
                ],
            ],
            'work-orders' => [
                'title'        => 'Ordres de travail',
                'add-action'   => 'Ajouter une ligne',
                'process-note' => 'Les ordres de travail seront générés une fois le processus de fabrication configuré.',
                'columns'      => [
                    'operation'          => 'Opération',
                    'work-center'        => 'Poste de travail',
                    'product'            => 'Produit',
                    'quantity-remaining' => 'Quantité restante',
                    'quantity-produced'  => 'Quantité produite',
                    'start'              => 'Début',
                    'end'                => 'Fin',
                    'expected-duration'  => 'Durée prévue',
                    'real-duration'      => 'Durée réelle',
                    'status'             => 'Statut',
                    'lot-serial'         => 'Lot/Série',
                ],
                'actions'      => [
                    'open-work-order' => [
                        'tooltip' => 'Ouvrir l\'ordre de travail',
                    ],

                    'done' => [
                        'label' => 'Terminé',
                    ],
                ],
            ],
            'by-products' => [
                'title'        => 'Sous-produits',
                'process-note' => 'Les sous-produits seront générés au fur et à mesure de la construction du processus de fabrication.',
                'columns'      => [
                    'product'    => 'Produit',
                    'to'         => 'Vers',
                    'to-produce' => 'À produire',
                    'uom'        => 'UDM',
                ],
            ],
            'miscellaneous' => [
                'title'  => 'Divers',
                'fields' => [
                    'operation-type'             => 'Type d\'opération',
                    'source'                     => 'Source',
                    'finished-products-location' => 'Emplacement des produits finis',
                    'company'                    => 'Société',
                ],
            ],
        ],
    ],

    'table' => [
        'columns' => [
            'reference'              => 'Référence',
            'start'                  => 'Début',
            'end'                    => 'Fin',
            'deadline'               => 'Échéance',
            'product'                => 'Produit',
            'lot-serial-number'      => 'Numéro de lot/série',
            'bill-of-material'       => 'Nomenclature',
            'source'                 => 'Source',
            'responsible'            => 'Responsable',
            'mo-readiness'           => 'Disponibilité de l\'OF',
            'component-status'       => 'Statut des composants',
            'quantity'               => 'Quantité',
            'uom'                    => 'UDM',
            'consumption-efficiency' => 'Efficacité de consommation',
            'expected-duration'      => 'Durée prévue',
            'real-duration'          => 'Durée réelle',
            'company'                => 'Société',
            'state'                  => 'État',
        ],
        'groups' => [
            'state'            => 'État',
            'product'          => 'Produit',
            'bill-of-material' => 'Nomenclature',
            'responsible'      => 'Responsable',
            'deadline'         => 'Échéance',
        ],

        'actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Ordre de fabrication supprimé',
                    'body'  => 'L\'ordre de fabrication a été supprimé avec succès.',
                ],

                'not-deletable' => [
                    'heading'      => 'Impossible de supprimer l\'ordre de fabrication',
                    'description'  => 'Seuls les ordres de fabrication en brouillon peuvent être supprimés. Cet ordre est à l\'état :state et possède déjà des ordres de travail et des mouvements de stock. Annulez-le plutôt.',
                    'close'        => 'Fermer',
                ],

                'failed' => [
                    'title' => 'Impossible de supprimer l\'ordre de fabrication',
                    'body'  => 'Cet ordre de fabrication est encore utilisé par d\'autres enregistrements. Annulez-le plutôt.',
                ],
            ],
        ],

        'bulk-actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Ordres de fabrication supprimés',
                    'body'  => 'Les ordres de fabrication sélectionnés ont été supprimés avec succès.',
                ],

                'not-deletable' => '{1} :count ordre de fabrication n\'est pas en brouillon et n\'a pas été supprimé. Annulez-le plutôt.|[2,*] :count ordres de fabrication ne sont pas en brouillon et n\'ont pas été supprimés. Annulez-les plutôt.',
                'failed'        => '{1} :count ordre de fabrication est encore utilisé par d\'autres enregistrements et n\'a pas été supprimé.|[2,*] :count ordres de fabrication sont encore utilisés par d\'autres enregistrements et n\'ont pas été supprimés.',
            ],
        ],
    ],

    'infolist' => [
        'sections' => [
            'general' => [
                'title'   => 'Général',
                'entries' => [
                    'product'                  => 'Produit',
                    'customer'                 => 'Client',
                    'destination-country'      => 'Pays de destination',
                    'scheduled-date'           => 'Date planifiée',
                    'responsible'              => 'Responsable',
                    'quantity'                 => 'Quantité',
                    'uom'                      => 'UDM',
                    'bill-of-material'         => 'Nomenclature',
                    'operation-type'           => 'Type d\'opération',
                    'consumption-efficiency'   => 'Efficacité de consommation',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Composants',
                'process-note' => 'Les composants seront disponibles une fois le processus de fabrication configuré.',
                'columns'      => [
                    'component' => 'Composant',
                    'quantity'  => 'Quantité',
                    'uom'       => 'UDM',
                ],
            ],
            'work-orders' => [
                'title'        => 'Ordres de travail',
                'process-note' => 'Les ordres de travail seront disponibles une fois le processus de fabrication configuré.',
                'columns'      => [
                    'operation'          => 'Opération',
                    'work-center'        => 'Poste de travail',
                    'product'            => 'Produit',
                    'quantity-remaining' => 'Quantité restante',
                    'expected-duration'  => 'Durée prévue',
                    'real-duration'      => 'Durée réelle',
                    'lot-serial'         => 'Lot/Série',
                    'start'              => 'Début',
                    'end'                => 'Fin',
                ],
            ],
            'by-products' => [
                'title'        => 'Sous-produits',
                'process-note' => 'Les sous-produits seront disponibles une fois le processus de fabrication configuré.',
                'columns'      => [
                    'product'    => 'Produit',
                    'to'         => 'Vers',
                    'to-produce' => 'À produire',
                    'uom'        => 'UDM',
                ],
            ],
            'miscellaneous' => [
                'title'   => 'Divers',
                'entries' => [
                    'operation-type'             => 'Type d\'opération',
                    'source'                     => 'Source',
                    'finished-products-location' => 'Emplacement des produits finis',
                    'company'                    => 'Société',
                ],
            ],
        ],
    ],

    'pages' => [
        'shared' => [
            'header-actions' => [
                'confirm' => [
                    'label'        => 'Confirmer',
                    'notification' => [
                        'title' => 'Ordre de fabrication confirmé',
                    ],
                ],

                'cancel' => [
                    'label'        => 'Annuler',
                    'notification' => [
                        'title' => 'Ordre de fabrication annulé',
                    ],
                ],
            ],
        ],
    ],
];
