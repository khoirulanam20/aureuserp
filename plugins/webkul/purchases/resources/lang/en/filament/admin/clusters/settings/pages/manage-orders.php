<?php

return [
    'title' => 'Manage Orders',

    'form' => [
        'enable-order-approval'                    => 'Purchase Order Approval',
        'enable-order-approval-helper-text'        => 'Request managers to approve orders above a minimum amount',
        'min-amount'                               => 'Minimum Amount',
        'approval-levels-helper-text'              => 'Levels approve one after another, from top to bottom. Without levels, any manager approves orders above the minimum amount.',
        'enable-lock-confirmed-orders'             => 'Lock Confirmed Orders',
        'enable-lock-confirmed-orders-helper-text' => 'Automatically lock confirmed orders to prevent editing',
        'enable-purchase-agreements'               => 'Purchase Agreements',
        'enable-purchase-agreements-helper-text'   => 'Manage blanket orders and purchase templates',
    ],
];
