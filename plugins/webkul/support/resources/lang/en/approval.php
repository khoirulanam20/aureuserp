<?php

return [
    'section'       => 'Approval',
    'waiting'       => 'Waiting: :level (:current/:total)',
    'not-your-turn' => 'This document is not waiting for your approval.',
    'still-waiting' => 'This document is still waiting for approval.',

    'chatter' => [
        'requested' => 'Approval requested: :level',
        'approved'  => 'Approved at level :level.',
        'rejected'  => 'Rejected at level :level. Reason: :reason',
    ],

    'actions' => [
        'approve' => [
            'label'        => 'Approve',
            'notification' => 'Approved',
        ],

        'reject' => [
            'label'        => 'Reject',
            'description'  => 'The document goes back to draft so it can be corrected and submitted again.',
            'reason'       => 'Reason',
            'notification' => 'Document rejected',
        ],
    ],

    'levels' => [
        'label'       => 'Approval Levels',
        'helper-text' => 'Levels approve one after another, from top to bottom.',
        'add'         => 'Add level',

        'fields' => [
            'name'                   => 'Level',
            'approvers'              => 'Approvers',
            'approvers-helper-text'  => 'One of them is enough. Only users with global or group access are listed.',
            'min-amount'             => 'Minimum Amount',
            'min-amount-helper-text' => 'In the company currency. Documents below it skip this level.',
        ],
    ],
];
