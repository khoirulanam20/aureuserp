<?php

return [
    'title' => 'Confirm',

    'notification' => [
        'confirmed' => [
            'title' => 'Quotation confirmed',
            'body'  => 'Quotation has been confirmed and converted to sale successfully.',
        ],

        'to-approve' => [
            'title' => 'Quotation sent for approval',
            'body'  => 'The quotation is waiting for approval and is not a sales order yet.',
        ],

        'error' => [
            'title' => 'Error',
            'body'  => 'An error occurred while confirming the quotation.',
        ],
    ],
];
