<?php

return [
    'title' => 'Criar ordens de produção',

    'modal' => [
        'heading'     => 'Criar ordens de produção',
        'description' => 'Uma ordem de produção em rascunho será criada para cada produto que tenha lista de materiais e ainda não tenha ordem de produção.',
    ],

    'notification' => [
        'created' => [
            'title' => ':count ordem(ns) de produção criada(s)',
        ],

        'nothing-created' => [
            'title' => 'Nenhuma ordem de produção criada',
        ],

        'skipped' => 'Ignorados (sem lista de materiais): :products',
    ],
];
