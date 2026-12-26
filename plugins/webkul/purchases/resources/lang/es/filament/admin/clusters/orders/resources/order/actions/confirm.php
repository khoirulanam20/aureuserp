<?php

return [
    'label'         => 'Confirmar pedido',
    'approve-label' => 'Aprobar',

    'action' => [
        'notification' => [
            'success' => [
                'title' => 'Pedido confirmado',
                'body'  => 'El pedido se ha confirmado correctamente.',
            ],

            'to-approve' => [
                'title' => 'Pedido enviado para aprobación',
                'body'  => 'El pedido está pendiente de aprobación y todavía no es un pedido de compra.',
            ],

            'approved' => [
                'title' => 'Pedido aprobado',
                'body'  => 'El pedido ha sido aprobado y ahora es un pedido de compra.',
            ],
        ],
    ],
];
