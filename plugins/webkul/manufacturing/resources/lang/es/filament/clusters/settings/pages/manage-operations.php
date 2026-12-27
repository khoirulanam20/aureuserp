<?php

return [
    'title' => 'Gestionar operaciones',

    'form' => [
        'enable-work-orders' => [
            'label'       => 'Órdenes de trabajo',
            'helper-text' => 'Ejecutar operaciones en centros de trabajo designados.',
            'link-text'   => 'Configurar centros de trabajo',
        ],

        'enable-work-order-dependencies' => [
            'label'       => 'Dependencias de órdenes de trabajo',
            'helper-text' => 'Definir el orden en que deben procesarse las órdenes de trabajo. Activar esta función desde la pestaña Varios de cada LdM.',
        ],

        'enable-order-approval' => [
            'label'       => 'Aprobación de órdenes de fabricación',
            'helper-text' => 'Las órdenes de fabricación necesitan aprobación, nivel por nivel, antes de confirmarse. El importe mínimo se compara con el costo de producción estimado',
        ],

        'enable-byproducts' => [
            'label'       => 'Subproductos',
            'helper-text' => 'Generar subproductos durante la producción (A + B → C + D).',
        ],

        'max-total-loss-percent' => [
            'label'       => 'Merma total máxima',
            'helper-text' => 'Avisa en la orden de fabricación cuando la merma desde la primera entrada pesada hasta la producción supera este porcentaje. La orden se puede guardar igualmente.',
        ],
    ],
];
