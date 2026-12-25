<?php

return [
    'label'         => 'Confirm Order',
    'approve-label' => 'Approve',

    'action' => [
        'notification' => [
            'success' => [
                'title' => 'Order confirmed',
                'body'  => 'The order has been confirmed successfully.',
            ],

            'to-approve' => [
                'title' => 'Order sent for approval',
                'body'  => 'The order is waiting for approval and is not a purchase order yet.',
            ],

            'approved' => [
                'title' => 'Order approved',
                'body'  => 'The order has been approved and is now a purchase order.',
            ],
        ],
    ],
];
