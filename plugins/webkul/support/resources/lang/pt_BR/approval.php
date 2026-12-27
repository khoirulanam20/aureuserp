<?php

return [
    'section'       => 'Aprovação',
    'waiting'       => 'Aguardando: :level (:current/:total)',
    'not-your-turn' => 'Este documento não está aguardando sua aprovação.',
    'still-waiting' => 'Este documento ainda aguarda aprovação.',

    'chatter' => [
        'requested' => 'Aprovação solicitada: :level',
        'approved'  => 'Aprovado no nível :level.',
        'rejected'  => 'Rejeitado no nível :level. Motivo: :reason',
    ],

    'actions' => [
        'approve' => [
            'label'        => 'Aprovar',
            'notification' => 'Aprovado',
        ],

        'reject' => [
            'label'        => 'Rejeitar',
            'description'  => 'O documento volta para rascunho para ser corrigido e enviado novamente.',
            'reason'       => 'Motivo',
            'notification' => 'Documento rejeitado',
        ],
    ],

    'levels' => [
        'label'       => 'Níveis de aprovação',
        'helper-text' => 'Os níveis aprovam um após o outro, de cima para baixo.',
        'add'         => 'Adicionar nível',

        'fields' => [
            'name'                   => 'Nível',
            'approvers'              => 'Aprovadores',
            'approvers-helper-text'  => 'Basta um deles. Somente usuários com acesso global ou de grupo são listados.',
            'min-amount'             => 'Valor mínimo',
            'min-amount-helper-text' => 'Na moeda da empresa. Documentos abaixo dele pulam este nível.',
        ],
    ],
];
