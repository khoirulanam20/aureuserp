<?php

return [
    'pending'      => 'Pendente',
    'approved'     => 'Aprovado',
    'approved-by'  => 'Aprovado por :name em :date',
    'notification' => 'Aprovação de pesagem atualizada',

    'approve' => [
        'heading'     => 'Aprovar a pesagem como :role?',
        'description' => 'Você assina os números salvos de Quantidade, A consumir e subprodutos. Alterações não salvas são descartadas.',
        'submit'      => 'Aprovar',
    ],

    'unsaved' => [
        'title' => 'Salve suas alterações primeiro',
        'body'  => 'Os números da pesagem na tela ainda não foram salvos. Salve-os antes de aprovar.',
    ],

    'revoke' => [
        'heading'     => 'Reabrir a aprovação de :role?',
        'description' => 'Os campos de pesagem podem ser editados novamente até que os dois supervisores aprovem.',
        'submit'      => 'Reabrir aprovação',
    ],
];
