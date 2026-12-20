<?php

return [
    'pending'      => 'Pending',
    'approved'     => 'Approved',
    'approved-by'  => 'Approved by :name on :date',
    'notification' => 'Weighing approval updated',

    'approve' => [
        'heading'     => 'Approve weighing as :role?',
        'description' => 'You sign the saved Quantity, To Consume and by-product numbers. Unsaved edits are discarded.',
        'submit'      => 'Approve',
    ],

    'unsaved' => [
        'title' => 'Save your changes first',
        'body'  => 'The weighing numbers on screen are not saved yet. Save them before approving.',
    ],

    'revoke' => [
        'heading'     => 'Reopen :role approval?',
        'description' => 'The weighing fields can be edited again until both supervisors approve.',
        'submit'      => 'Reopen approval',
    ],
];
