<?php

return [
    'title' => 'Gestionar presupuesto y pedido',

    'breadcrumb' => 'Gestionar presupuesto y pedido',

    'navigation' => [
        'title' => 'Gestionar presupuesto y pedido',
    ],

    'form' => [
        'fields' => [
            'validity-suffix'         => 'días',
            'validity'                => 'Validez predeterminada del presupuesto',
            'validity-help'           => 'El número predeterminado de días durante los cuales un presupuesto es válido.',
            'lock-confirm-sales'      => 'Bloquear ventas confirmadas',
            'lock-confirm-sales-help' => 'Si está habilitado, el pedido de venta se bloqueará tras su confirmación.',
            'order-approval'          => 'Aprobación de pedidos de venta',
            'order-approval-help'     => 'Los presupuestos necesitan aprobación, nivel por nivel, antes de convertirse en pedidos de venta',
        ],
    ],
];
