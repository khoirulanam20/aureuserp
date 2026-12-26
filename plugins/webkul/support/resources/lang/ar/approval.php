<?php

return [
    'section'       => 'الموافقة',
    'waiting'       => 'في الانتظار: :level (:current/:total)',
    'not-your-turn' => 'هذا المستند لا ينتظر موافقتك.',
    'still-waiting' => 'لا يزال هذا المستند في انتظار الموافقة.',

    'chatter' => [
        'requested' => 'طلب موافقة: :level',
        'approved'  => 'تمت الموافقة في المستوى :level.',
        'rejected'  => 'تم الرفض في المستوى :level. السبب: :reason',
    ],

    'actions' => [
        'approve' => [
            'label'        => 'موافقة',
            'notification' => 'تمت الموافقة',
        ],

        'reject' => [
            'label'        => 'رفض',
            'description'  => 'يعود المستند إلى مسودة ليتم تصحيحه وتقديمه مرة أخرى.',
            'reason'       => 'السبب',
            'notification' => 'تم رفض المستند',
        ],
    ],

    'levels' => [
        'label'       => 'مستويات الموافقة',
        'helper-text' => 'توافق المستويات واحدًا تلو الآخر من الأعلى إلى الأسفل.',
        'add'         => 'إضافة مستوى',

        'fields' => [
            'name'                   => 'المستوى',
            'approvers'              => 'الموافقون',
            'approvers-helper-text'  => 'يكفي أحدهم. تظهر فقط حسابات المستخدمين ذات الوصول العام أو وصول المجموعة.',
            'min-amount'             => 'الحد الأدنى للمبلغ',
            'min-amount-helper-text' => 'بعملة الشركة. المستندات الأقل منه تتخطى هذا المستوى.',
        ],
    ],
];
