<?php

return [
    'label'         => 'Producir todo',
    'partial-label' => 'Producir',

    'modal' => [
        'consumption-warning' => [
            'heading'     => 'Advertencia de consumo',
            'description' => 'Algunos productos se consumieron en cantidad distinta a la esperada. ¿Desea validar la orden de fabricación con las cantidades actuales?',

            'form' => [
                'product'    => 'Producto',
                'to-consume' => 'A consumir',
                'consumed'   => 'Consumido',
                'uom'        => 'Unidad de medida',
            ],

            'actions' => [
                'confirm' => [
                    'label' => 'Confirmar',
                ],

                'set-quantities' => [
                    'label' => 'Establecer cantidades y confirmar',
                ],
            ],
        ],

        'reservation-warning' => [
            'heading'     => 'Advertencia de existencias reservadas',
            'description' => 'Esta orden usa componentes reservados para otros documentos. Si continúa, esos documentos perderán las cantidades siguientes.',

            'form' => [
                'component' => 'Componente',
                'quantity'  => 'Cantidad usada',
                'uom'       => 'Unidad de medida',
                'document'  => 'Reservado para',
            ],

            'actions' => [
                'continue' => [
                    'label' => 'Continuar',
                ],
            ],
        ],

        'produced-warning' => [
            'heading'     => 'La cantidad producida es distinta a la esperada',
            'description' => 'La cantidad producida es distinta a la esperada. ¿Desea confirmar la orden de fabricación con la cantidad actual?',
        ],
    ],

    'notification' => [
        'success' => [
            'title' => 'Orden de fabricación completada',
            'body'  => 'La orden de fabricación ha sido completada correctamente.',
        ],
    ],
];
