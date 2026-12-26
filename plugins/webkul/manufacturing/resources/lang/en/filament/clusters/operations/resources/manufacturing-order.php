<?php

return [
    'navigation' => [
        'title' => 'Manufacturing Orders',
        'group' => 'Operations',
    ],

    'form' => [
        'total-loss-warning' => [
            'heading' => 'Total loss above limit',
        ],

        'sections' => [
            'general' => [
                'title'  => 'General',
                'fields' => [
                    'product'                => 'Product',
                    'customer'               => 'Customer',
                    'destination-country'    => 'Destination Country',
                    'quantity'               => 'Quantity',
                    'uom'                    => 'UoM',
                    'bill-of-material'       => 'Bill of Material',
                    'scheduled-date'         => 'Scheduled Date',
                    'scheduled-end'          => 'Scheduled End',
                    'responsible'            => 'Responsible',
                    'to-produce'             => 'To Produce',
                    'to-produce-placeholder' => 'Image preview',
                    'uom-placeholder'        => 'UoM',
                    'process-loss'           => 'Process Loss',
                    'total-loss'             => 'Total Loss',
                    'output-exceeds-input'   => 'Output (:output) cannot exceed the components consumed (:input).',
                ],
                'bill-of-material-change' => [
                    'heading'     => 'Change Bill of Material?',
                    'description' => 'Components and Work Orders you have edited will be refilled from the new Bill of Material.',
                    'submit'      => 'Continue',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Components',
                'add-action'   => 'Add a line',
                'process-note' => 'Components will be generated as the manufacturing process is built.',
                'columns'      => [
                    'component'                       => 'Product',
                    'from'                            => 'From',
                    'to-consume'                      => 'To Consume',
                    'to-consume-tooltip'              => 'Insufficient quantity available',
                    'to-consume-not-reserved-tooltip' => 'Not fully reserved: :reserved of :required :uom reserved',
                    'quantity'                        => 'Quantity',
                    'uom'                             => 'UoM',
                    'forecast'                        => 'Forecast',
                ],
                'actions' => [
                    'create-purchase'            => 'Create Purchase',
                    'create-manufacturing-order' => [
                        'label'               => 'Create Manufacturing Order',
                        'description'         => 'A draft manufacturing order will be created for the missing quantity of this component.',
                        'notification'        => 'Draft manufacturing order :order created',
                        'open'                => 'Open',
                        'no-bill-of-material' => [
                            'title' => 'Cannot create a manufacturing order',
                            'body'  => ':product has no bill of material. Create one first.',
                        ],
                    ],
                    'create-purchase' => 'Create Purchase',
                    'on-order'        => 'On order: :quantity :uom (:orders)',
                ],
            ],
            'work-orders' => [
                'title'        => 'Work Orders',
                'add-action'   => 'Add a line',
                'process-note' => 'Work orders will be generated after the manufacturing process is configured.',
                'columns'      => [
                    'operation'          => 'Operation',
                    'work-center'        => 'Work Center',
                    'product'            => 'Product',
                    'quantity-remaining' => 'Quantity Remaining',
                    'quantity-produced'  => 'Quantity Produced',
                    'start'              => 'Start',
                    'end'                => 'End',
                    'expected-duration'  => 'Expected Duration',
                    'real-duration'      => 'Real Duration',
                    'status'             => 'Status',
                    'lot-serial'         => 'Lot/Serial',
                ],
                'actions'      => [
                    'open-work-order' => [
                        'tooltip' => 'Open work order',
                    ],

                    'done' => [
                        'label' => 'Done',
                    ],
                ],
            ],
            'by-products' => [
                'title'        => 'By-Products',
                'process-note' => 'By-products will be generated as the manufacturing process is built.',
                'columns'      => [
                    'product'    => 'Product',
                    'to'         => 'To',
                    'to-produce' => 'To Produce',
                    'uom'        => 'UoM',
                ],
            ],
            'miscellaneous' => [
                'title'  => 'Miscellaneous',
                'fields' => [
                    'operation-type'             => 'Operation Type',
                    'source'                     => 'Source',
                    'finished-products-location' => 'Finished Products Location',
                    'company'                    => 'Company',
                ],
            ],
        ],
    ],

    'table' => [
        'columns' => [
            'reference'              => 'Reference',
            'start'                  => 'Start',
            'end'                    => 'End',
            'deadline'               => 'Deadline',
            'product'                => 'Product',
            'lot-serial-number'      => 'Lot/Serial Number',
            'bill-of-material'       => 'Bill of Material',
            'source'                 => 'Source',
            'responsible'            => 'Responsible',
            'mo-readiness'           => 'MO Readiness',
            'component-status'       => 'Component Status',
            'quantity'               => 'Quantity',
            'uom'                    => 'UoM',
            'consumption-efficiency' => 'Consumption Efficiency',
            'expected-duration'      => 'Expected Duration',
            'real-duration'          => 'Real Duration',
            'company'                => 'Company',
            'state'                  => 'State',
        ],
        'groups' => [
            'state'            => 'State',
            'product'          => 'Product',
            'bill-of-material' => 'Bill of Material',
            'responsible'      => 'Responsible',
            'deadline'         => 'Deadline',
        ],

        'actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Manufacturing order deleted',
                    'body'  => 'The manufacturing order has been deleted successfully.',
                ],

                'not-deletable' => [
                    'heading'      => 'Manufacturing order cannot be deleted',
                    'description'  => 'Only draft manufacturing orders can be deleted. This order is :state and already has work orders and stock moves. Cancel it instead.',
                    'close'        => 'Close',
                ],

                'failed' => [
                    'title' => 'Manufacturing order cannot be deleted',
                    'body'  => 'This manufacturing order is still used by other records. Cancel it instead.',
                ],
            ],
        ],

        'bulk-actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Manufacturing orders deleted',
                    'body'  => 'The selected manufacturing orders have been deleted successfully.',
                ],

                'not-deletable' => '{1} :count manufacturing order is not a draft and was not deleted. Cancel it instead.|[2,*] :count manufacturing orders are not drafts and were not deleted. Cancel them instead.',
                'failed'        => '{1} :count manufacturing order is still used by other records and was not deleted.|[2,*] :count manufacturing orders are still used by other records and were not deleted.',
            ],
        ],
    ],

    'infolist' => [
        'sections' => [
            'general' => [
                'title'   => 'General',
                'entries' => [
                    'product'                  => 'Product',
                    'customer'                 => 'Customer',
                    'destination-country'      => 'Destination Country',
                    'scheduled-date'           => 'Scheduled Date',
                    'responsible'              => 'Responsible',
                    'quantity'                 => 'Quantity',
                    'uom'                      => 'UoM',
                    'bill-of-material'         => 'Bill of Material',
                    'operation-type'           => 'Operation Type',
                    'consumption-efficiency'   => 'Consumption Efficiency',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Components',
                'process-note' => 'Components will be available after the manufacturing process is configured.',
                'columns'      => [
                    'component' => 'Component',
                    'quantity'  => 'Quantity',
                    'uom'       => 'UoM',
                ],
            ],
            'work-orders' => [
                'title'        => 'Work Orders',
                'process-note' => 'Work orders will be available after the manufacturing process is configured.',
                'columns'      => [
                    'operation'          => 'Operation',
                    'work-center'        => 'Work Center',
                    'product'            => 'Product',
                    'quantity-remaining' => 'Quantity Remaining',
                    'expected-duration'  => 'Expected Duration',
                    'real-duration'      => 'Real Duration',
                    'lot-serial'         => 'Lot/Serial',
                    'start'              => 'Start',
                    'end'                => 'End',
                ],
            ],
            'by-products' => [
                'title'        => 'By-Products',
                'process-note' => 'By-products will be available after the manufacturing process is configured.',
                'columns'      => [
                    'product'    => 'Product',
                    'to'         => 'To',
                    'to-produce' => 'To Produce',
                    'uom'        => 'UoM',
                ],
            ],
            'miscellaneous' => [
                'title'   => 'Miscellaneous',
                'entries' => [
                    'operation-type'             => 'Operation Type',
                    'source'                     => 'Source',
                    'finished-products-location' => 'Finished Products Location',
                    'company'                    => 'Company',
                ],
            ],
        ],
    ],

    'pages' => [
        'shared' => [
            'header-actions' => [
                'confirm' => [
                    'label'        => 'Confirm',
                    'notification' => [
                        'title' => 'Manufacturing order confirmed',
                    ],
                ],

                'cancel' => [
                    'label'        => 'Cancel',
                    'notification' => [
                        'title' => 'Manufacturing order canceled',
                    ],
                ],
            ],
        ],
    ],
];
