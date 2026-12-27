<?php

return [
    'title' => 'Gerenciar orçamento e pedido',

    'breadcrumb' => 'Gerenciar orçamento e pedido',

    'navigation' => [
        'title' => 'Gerenciar orçamento e pedido',
    ],

    'form' => [
        'fields' => [
            'validity-suffix'         => 'dias',
            'validity'                => 'Validade padrão da orçamento',
            'validity-help'           => 'O número padrão de dias em que uma orçamento é válida.',
            'lock-confirm-sales'      => 'Bloquear vendas confirmadas',
            'lock-confirm-sales-help' => 'Se habilitado, o pedido de venda será bloqueado após a confirmação.',
            'order-approval'          => 'Aprovação de pedido de venda',
            'order-approval-help'     => 'Os orçamentos precisam de aprovação, nível por nível, antes de se tornarem pedidos de venda',
        ],
    ],
];
