<?php

return [
    'label'         => 'Confirmar pedido',
    'approve-label' => 'Aprovar',

    'action' => [
        'notification' => [
            'success' => [
                'title' => 'Pedido confirmado',
                'body'  => 'O pedido foi confirmado com sucesso.',
            ],

            'to-approve' => [
                'title' => 'Pedido enviado para aprovação',
                'body'  => 'O pedido está aguardando aprovação e ainda não é um pedido de compra.',
            ],

            'approved' => [
                'title' => 'Pedido aprovado',
                'body'  => 'O pedido foi aprovado e agora é um pedido de compra.',
            ],
        ],
    ],
];
