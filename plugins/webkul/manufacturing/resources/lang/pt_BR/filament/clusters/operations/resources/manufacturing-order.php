<?php

return [
    'navigation' => [
        'title' => 'Ordens de produção',
        'group' => 'Operações',
    ],

    'form' => [
        'total-loss-warning' => [
            'heading' => 'Perda total acima do limite',
        ],

        'sections' => [
            'general' => [
                'title'  => 'Geral',
                'fields' => [
                    'product'                => 'Produto',
                    'customer'               => 'Cliente',
                    'destination-country'    => 'País de destino',
                    'quantity'               => 'Quantidade',
                    'uom'                    => 'Unidade de medida',
                    'bill-of-material'       => 'Lista de materiais',
                    'scheduled-date'         => 'Data agendada',
                    'scheduled-end'          => 'Término agendado',
                    'responsible'            => 'Responsável',
                    'to-produce'             => 'A produzir',
                    'to-produce-placeholder' => 'Pré-visualização da imagem',
                    'uom-placeholder'        => 'Unidade de medida',
                    'process-loss'           => 'Perda do processo',
                    'total-loss'             => 'Perda total',
                    'output-exceeds-input'   => 'A produção (:output) não pode exceder os componentes consumidos (:input).',
                ],
                'bill-of-material-change' => [
                    'heading'     => 'Alterar a lista de materiais?',
                    'description' => 'Os componentes e ordens de trabalho que você editou serão preenchidos novamente a partir da nova lista de materiais.',
                    'submit'      => 'Continuar',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Componentes',
                'add-action'   => 'Adicionar uma linha',
                'process-note' => 'Os componentes serão gerados conforme o processo de produção for construído.',
                'columns'      => [
                    'component'                       => 'Produto',
                    'from'                            => 'De',
                    'to-consume'                      => 'A consumir',
                    'to-consume-tooltip'              => 'Quantidade disponível insuficiente',
                    'to-consume-not-reserved-tooltip' => 'Não totalmente reservado: :reserved de :required :uom reservados',
                    'quantity'                        => 'Quantidade',
                    'uom'                             => 'Unidade de medida',
                    'forecast'                        => 'Previsão',
                ],
                'actions' => [
                    'create-purchase'            => 'Criar compra',
                    'create-manufacturing-order' => [
                        'label'               => 'Criar ordem de fabricação',
                        'description'         => 'Uma ordem de fabricação em rascunho será criada para a quantidade faltante deste componente.',
                        'notification'        => 'Ordem de fabricação :order criada em rascunho',
                        'open'                => 'Abrir',
                        'no-bill-of-material' => [
                            'title' => 'Não é possível criar a ordem de fabricação',
                            'body'  => ':product não tem lista de materiais. Crie uma primeiro.',
                        ],
                    ],
                    'create-purchase' => 'Criar compra',
                    'on-order'        => 'Em pedido: :quantity :uom (:orders)',
                ],
            ],
            'work-orders' => [
                'title'        => 'Ordens de trabalho',
                'add-action'   => 'Adicionar uma linha',
                'process-note' => 'As ordens de trabalho serão geradas depois que o processo de produção for configurado.',
                'columns'      => [
                    'operation'          => 'Operação',
                    'work-center'        => 'Centro de trabalho',
                    'product'            => 'Produto',
                    'quantity-remaining' => 'Quantidade restante',
                    'quantity-produced'  => 'Quantidade produzida',
                    'start'              => 'Início',
                    'end'                => 'Fim',
                    'expected-duration'  => 'Duração esperada',
                    'real-duration'      => 'Duração real',
                    'status'             => 'Status',
                    'lot-serial'         => 'Lote/Série',
                ],
                'actions' => [
                    'open-work-order' => [
                        'tooltip' => 'Abrir ordem de trabalho',
                    ],

                    'done' => [
                        'label' => 'Concluído',
                    ],
                ],
            ],
            'by-products' => [
                'title'        => 'Subprodutos',
                'process-note' => 'Os subprodutos serão gerados conforme o processo de produção for construído.',
                'columns'      => [
                    'product'    => 'Produto',
                    'to'         => 'Para',
                    'to-produce' => 'A produzir',
                    'uom'        => 'Unidade de medida',
                ],
            ],
            'miscellaneous' => [
                'title'  => 'Diversos',
                'fields' => [
                    'operation-type'             => 'Tipo de operação',
                    'source'                     => 'Origem',
                    'finished-products-location' => 'Local dos produtos acabados',
                    'company'                    => 'Empresa',
                ],
            ],
        ],
    ],

    'table' => [
        'columns' => [
            'reference'              => 'Referência',
            'start'                  => 'Início',
            'end'                    => 'Fim',
            'deadline'               => 'Prazo final',
            'product'                => 'Produto',
            'lot-serial-number'      => 'Número de lote/série',
            'bill-of-material'       => 'Lista de materiais',
            'source'                 => 'Origem',
            'responsible'            => 'Responsável',
            'mo-readiness'           => 'Prontidão da OP',
            'component-status'       => 'Status dos componentes',
            'quantity'               => 'Quantidade',
            'uom'                    => 'Unidade de medida',
            'consumption-efficiency' => 'Eficiência de consumo',
            'expected-duration'      => 'Duração esperada',
            'real-duration'          => 'Duração real',
            'company'                => 'Empresa',
            'state'                  => 'Estado',
        ],
        'groups' => [
            'state'            => 'Estado',
            'product'          => 'Produto',
            'bill-of-material' => 'Lista de materiais',
            'responsible'      => 'Responsável',
            'deadline'         => 'Prazo final',
        ],

        'actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Ordem de produção excluída',
                    'body'  => 'A ordem de produção foi excluída com sucesso.',
                ],

                'not-deletable' => [
                    'heading'      => 'Não é possível excluir a ordem de produção',
                    'description'  => 'Somente ordens de produção em rascunho podem ser excluídas. Esta ordem está no estado :state e já possui ordens de trabalho e movimentações de estoque. Cancele-a em vez disso.',
                    'close'        => 'Fechar',
                ],

                'failed' => [
                    'title' => 'Não é possível excluir a ordem de produção',
                    'body'  => 'Esta ordem de produção ainda é usada por outros registros. Cancele-a em vez disso.',
                ],
            ],
        ],

        'bulk-actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Ordens de produção excluídas',
                    'body'  => 'As ordens de produção selecionadas foram excluídas com sucesso.',
                ],

                'not-deletable' => '{1} :count ordem de produção não é um rascunho e não foi excluída. Cancele-a em vez disso.|[2,*] :count ordens de produção não são rascunhos e não foram excluídas. Cancele-as em vez disso.',
                'failed'        => '{1} :count ordem de produção ainda é usada por outros registros e não foi excluída.|[2,*] :count ordens de produção ainda são usadas por outros registros e não foram excluídas.',
            ],
        ],
    ],

    'infolist' => [
        'sections' => [
            'general' => [
                'title'   => 'Geral',
                'entries' => [
                    'product'                  => 'Produto',
                    'customer'                 => 'Cliente',
                    'destination-country'      => 'País de destino',
                    'scheduled-date'           => 'Data agendada',
                    'responsible'              => 'Responsável',
                    'quantity'                 => 'Quantidade',
                    'uom'                      => 'Unidade de medida',
                    'bill-of-material'         => 'Lista de materiais',
                    'operation-type'           => 'Tipo de operação',
                    'consumption-efficiency'   => 'Eficiência de consumo',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Componentes',
                'process-note' => 'Os componentes estarão disponíveis depois que o processo de produção for configurado.',
                'columns'      => [
                    'component' => 'Componente',
                    'quantity'  => 'Quantidade',
                    'uom'       => 'Unidade de medida',
                ],
            ],
            'work-orders' => [
                'title'        => 'Ordens de trabalho',
                'process-note' => 'As ordens de trabalho estarão disponíveis depois que o processo de produção for configurado.',
                'columns'      => [
                    'operation'          => 'Operação',
                    'work-center'        => 'Centro de trabalho',
                    'product'            => 'Produto',
                    'quantity-remaining' => 'Quantidade restante',
                    'expected-duration'  => 'Duração esperada',
                    'real-duration'      => 'Duração real',
                    'lot-serial'         => 'Lote/Série',
                    'start'              => 'Início',
                    'end'                => 'Fim',
                ],
            ],
            'by-products' => [
                'title'        => 'Subprodutos',
                'process-note' => 'Os subprodutos estarão disponíveis depois que o processo de produção for configurado.',
                'columns'      => [
                    'product'    => 'Produto',
                    'to'         => 'Para',
                    'to-produce' => 'A produzir',
                    'uom'        => 'Unidade de medida',
                ],
            ],
            'miscellaneous' => [
                'title'   => 'Diversos',
                'entries' => [
                    'operation-type'             => 'Tipo de operação',
                    'source'                     => 'Origem',
                    'finished-products-location' => 'Local dos produtos acabados',
                    'company'                    => 'Empresa',
                ],
            ],
        ],
    ],

    'pages' => [
        'shared' => [
            'header-actions' => [
                'confirm' => [
                    'label'        => 'Confirmar',
                    'notification' => [
                        'title' => 'Ordem de produção confirmada',
                    ],
                ],

                'cancel' => [
                    'label'        => 'Cancelar',
                    'notification' => [
                        'title' => 'Ordem de produção cancelada',
                    ],
                ],
            ],
        ],
    ],
];
