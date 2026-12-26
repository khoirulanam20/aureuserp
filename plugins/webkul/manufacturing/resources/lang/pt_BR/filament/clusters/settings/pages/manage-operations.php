<?php

return [
    'title' => 'Gerenciar operações',

    'form' => [
        'enable-work-orders' => [
            'label'       => 'Ordens de trabalho',
            'helper-text' => 'Executar operações nos centros de trabalho designados.',
            'link-text'   => 'Configurar centros de trabalho',
        ],

        'enable-work-order-dependencies' => [
            'label'       => 'Dependências da ordem de trabalho',
            'helper-text' => 'Defina a sequência em que as ordens de trabalho devem ser processadas. Habilite este recurso na aba Diversos de cada lista de materiais.',
        ],

        'enable-order-approval' => [
            'label'       => 'Aprovação de ordem de produção',
            'helper-text' => 'As ordens de produção precisam de aprovação, nível por nível, antes de serem confirmadas. O valor mínimo é comparado com o custo de produção estimado',
        ],

        'enable-byproducts' => [
            'label'       => 'Subprodutos',
            'helper-text' => 'Gerar subprodutos durante a produção (A + B → C + D).',
        ],

        'max-total-loss-percent' => [
            'label'       => 'Perda total máxima',
            'helper-text' => 'Avisa na ordem de produção quando a perda da primeira entrada pesada até a produção ultrapassa esta porcentagem. A ordem ainda pode ser salva.',
        ],
    ],
];
