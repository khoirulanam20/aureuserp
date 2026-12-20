<?php

return [
    'pending'      => 'Pendiente',
    'approved'     => 'Aprobado',
    'approved-by'  => 'Aprobado por :name el :date',
    'notification' => 'Aprobación de pesaje actualizada',

    'approve' => [
        'heading'     => '¿Aprobar el pesaje como :role?',
        'description' => 'Firma las cifras guardadas de Cantidad, A consumir y subproductos. Los cambios sin guardar se descartan.',
        'submit'      => 'Aprobar',
    ],

    'unsaved' => [
        'title' => 'Guarde sus cambios primero',
        'body'  => 'Las cifras de pesaje en pantalla aún no están guardadas. Guárdelas antes de aprobar.',
    ],

    'revoke' => [
        'heading'     => '¿Reabrir la aprobación de :role?',
        'description' => 'Los campos de pesaje se pueden editar de nuevo hasta que ambos supervisores aprueben.',
        'submit'      => 'Reabrir aprobación',
    ],
];
