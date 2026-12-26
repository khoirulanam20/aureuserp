<?php

return [
    'title' => 'Manage Operations',

    'form' => [
        'enable-work-orders' => [
            'label'       => 'Work Orders',
            'helper-text' => 'Execute operations at designated work centers.',
            'link-text'   => 'Configure work centers',
        ],

        'enable-work-order-dependencies' => [
            'label'       => 'Work Order Dependencies',
            'helper-text' => 'Set the sequence in which work orders should be processed. Enable this feature from the Miscellaneous tab of each BoM.',
        ],

        'enable-order-approval' => [
            'label'       => 'Manufacturing Order Approval',
            'helper-text' => 'Manufacturing orders need approval, level by level, before they are confirmed. The minimum amount is compared with the estimated production cost',
        ],

        'enable-byproducts' => [
            'label'       => 'Byproducts',
            'helper-text' => 'Generate by-products during production (A + B → C + D).',
        ],

        'max-total-loss-percent' => [
            'label'       => 'Maximum Total Loss',
            'helper-text' => 'Warn on a manufacturing order when the loss from the first weighed input to its output exceeds this percentage. The order can still be saved.',
        ],
    ],
];
