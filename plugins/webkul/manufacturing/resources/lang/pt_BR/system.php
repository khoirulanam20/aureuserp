<?php

return [
    'manufacturing-manager' => [
        'unplan-order' => [
            'work-orders-already-done'    => 'Algumas ordens de trabalho já foram concluídas, portanto não é possível remover o planejamento desta ordem de produção.',
            'work-orders-already-started' => 'Algumas ordens de trabalho já foram iniciadas, portanto não é possível remover o planejamento desta ordem de produção.',
        ],
    ],

    'work-center-productivity-log' => [
        'time-tracking'                    => 'Controle de tempo: :name',
        'no-performance-productivity-loss' => 'Você precisa definir pelo menos uma perda de produtividade não arquivada na categoria \'Desempenho\'. Crie nas configurações.',
    ],

    'work-center' => [
        'already-unblocked' => 'Já foi desbloqueado.',
    ],

    'work-order' => [
        'unblock-work-center'        => 'Desbloqueie o centro de trabalho para iniciar a ordem de trabalho.',
        'already-done-or-cancelled'  => 'Você não pode iniciar uma ordem de trabalho que já esteja concluída ou cancelada',
        'no-calendar-on-work-center' => 'Não há calendário definido no centro de trabalho :name.',
        'no-productivity-loss'       => 'Você precisa definir pelo menos uma perda de produtividade na categoria \'Produtividade\'. Crie nas configurações.',
        'no-performance-loss'        => 'Você precisa definir pelo menos uma perda de produtividade na categoria \'Desempenho\'. Crie nas configurações.',
        'impossible-to-plan'         => 'Impossível planejar a ordem de trabalho. Verifique as disponibilidades do centro de trabalho.',
    ],

    'procurement' => [
        'no-bill-of-material' => 'Nenhuma lista de materiais encontrada para fabricar :product. Crie uma ou remova a rota Fabricar do produto.',
    ],

    'order' => [
        'product-in-byproducts'                    => 'Você não pode ter :product como produto acabado e nos subprodutos',
        'missing-lot-serial-number'                => 'Você precisa fornecer Número de lote/série para os produtos e "consumi-los": :missing_products',
        'serial-number-already-produced'           => 'Este número de série do produto :product já foi produzido',
        'byproduct-serial-number-already-produced' => 'O número de série :number usado no subproduto :product já foi produzido',
        'component-serial-number-consumed'         => 'O número de série :number usado no componente :component já foi consumido',
        'insufficient-component-stock'             => 'Estoque insuficiente para produzir esta ordem: :components. Receba o estoque ou reduza a quantidade primeiro.',
        'insufficient-component-stock-item'        => ':component (necessário :required :uom, em estoque :available :uom)',
        'reserved-component-item'                  => ':component (:quantity :uom de :document)',
        'reserved-components-changed'              => 'Não produzido, porque também usaria estoque reservado para outros documentos: :components. Pressione Produzir novamente para revisar.',
        'multiple-component-lots'                  => 'Esta ordem de produção usa quantidades reais e deve consumir um único lote, mas seus componentes usam vários: :lots',
        'total-loss-warning'                       => 'Lote :lot: a perda total :total_loss está acima do limite de :limit%. Perda do processo: :process_loss.',
        'weighing-approved'                        => ':role aprovou a pesagem.',
        'weighing-revoked'                         => ':role reabriu a aprovação da pesagem.',
        'weighing-reset'                           => 'Os números da pesagem mudaram, então as duas aprovações foram reabertas.',
        'weighing-slots'                           => [
            'raw_material' => 'Supervisor de matéria-prima',
            'milling'      => 'Supervisor de moagem',
        ],
        'components-availability'                  => [
            'available'     => 'Disponível',
            'not-available' => 'Indisponível',
            'expected'      => 'Esperado em :date',
        ],
    ],
];
