<?php

return [
    'navigation' => [
        'title' => 'أوامر التصنيع',
        'group' => 'العمليات',
    ],

    'form' => [
        'total-loss-warning' => [
            'heading' => 'إجمالي الفاقد أعلى من الحد',
        ],

        'sections' => [
            'general' => [
                'title'  => 'عام',
                'fields' => [
                    'product'                => 'المنتج',
                    'customer'               => 'العميل',
                    'destination-country'    => 'بلد الوجهة',
                    'quantity'               => 'الكمية',
                    'uom'                    => 'وحدة القياس',
                    'bill-of-material'       => 'قائمة المواد',
                    'scheduled-date'         => 'التاريخ المجدول',
                    'scheduled-end'          => 'نهاية الجدول',
                    'responsible'            => 'المسؤول',
                    'to-produce'             => 'للإنتاج',
                    'to-produce-placeholder' => 'معاينة الصورة',
                    'uom-placeholder'        => 'وحدة القياس',
                    'process-loss'           => 'فاقد العملية',
                    'total-loss'             => 'إجمالي الفاقد',
                    'output-exceeds-input'   => 'لا يمكن أن يتجاوز الناتج (:output) المكونات المستهلكة (:input).',
                ],
                'bill-of-material-change' => [
                    'heading'     => 'تغيير قائمة المواد؟',
                    'description' => 'سيتم إعادة تعبئة المكونات وأوامر العمل التي قمت بتعديلها من قائمة المواد الجديدة.',
                    'submit'      => 'متابعة',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'المكونات',
                'add-action'   => 'إضافة سطر',
                'process-note' => 'سيتم إنشاء المكونات عند بناء عملية التصنيع.',
                'columns'      => [
                    'component'                       => 'المنتج',
                    'from'                            => 'من',
                    'to-consume'                      => 'للاستهلاك',
                    'to-consume-tooltip'              => 'الكمية المتاحة غير كافية',
                    'to-consume-not-reserved-tooltip' => 'غير محجوز بالكامل: تم حجز :reserved من :required :uom',
                    'quantity'                        => 'الكمية',
                    'uom'                             => 'وحدة القياس',
                    'forecast'                        => 'التوقع',
                ],
                'actions' => [
                    'create-purchase'            => 'إنشاء طلب شراء',
                    'create-manufacturing-order' => [
                        'label'               => 'إنشاء أمر تصنيع',
                        'description'         => 'سيتم إنشاء أمر تصنيع كمسودة للكمية الناقصة من هذا المكون.',
                        'notification'        => 'تم إنشاء مسودة أمر التصنيع :order',
                        'open'                => 'فتح',
                        'no-bill-of-material' => [
                            'title' => 'لا يمكن إنشاء أمر تصنيع',
                            'body'  => 'المنتج :product ليس له قائمة مواد. أنشئ واحدة أولاً.',
                        ],
                    ],
                    'create-purchase' => 'إنشاء طلب شراء',
                    'on-order'        => 'قيد الطلب: :quantity :uom (:orders)',
                ],
            ],
            'work-orders' => [
                'title'        => 'أوامر العمل',
                'add-action'   => 'إضافة سطر',
                'process-note' => 'سيتم إنشاء أوامر العمل بعد تكوين عملية التصنيع.',
                'columns'      => [
                    'operation'          => 'العملية',
                    'work-center'        => 'مركز العمل',
                    'product'            => 'المنتج',
                    'quantity-remaining' => 'الكمية المتبقية',
                    'quantity-produced'  => 'الكمية المنتجة',
                    'start'              => 'البدء',
                    'end'                => 'الانتهاء',
                    'expected-duration'  => 'المدة المتوقعة',
                    'real-duration'      => 'المدة الفعلية',
                    'status'             => 'الحالة',
                    'lot-serial'         => 'رقم الدفعة/التسلسل',
                ],
                'actions'      => [
                    'open-work-order' => [
                        'tooltip' => 'فتح أمر العمل',
                    ],

                    'done' => [
                        'label' => 'تم',
                    ],
                ],
            ],
            'by-products' => [
                'title'        => 'المنتجات الثانوية',
                'process-note' => 'سيتم إنشاء المنتجات الثانوية عند بناء عملية التصنيع.',
                'columns'      => [
                    'product'    => 'المنتج',
                    'to'         => 'إلى',
                    'to-produce' => 'للإنتاج',
                    'uom'        => 'وحدة القياس',
                ],
            ],
            'miscellaneous' => [
                'title'  => 'متفرقات',
                'fields' => [
                    'operation-type'             => 'نوع العملية',
                    'source'                     => 'المصدر',
                    'finished-products-location' => 'موقع المنتجات النهائية',
                    'company'                    => 'الشركة',
                ],
            ],
        ],
    ],

    'table' => [
        'columns' => [
            'reference'              => 'المرجع',
            'start'                  => 'البداية',
            'end'                    => 'النهاية',
            'deadline'               => 'الموعد النهائي',
            'product'                => 'المنتج',
            'lot-serial-number'      => 'رقم الدفعة/التسلسل',
            'bill-of-material'       => 'قائمة المواد',
            'source'                 => 'المصدر',
            'responsible'            => 'المسؤول',
            'mo-readiness'           => 'جاهزية أمر التصنيع',
            'component-status'       => 'حالة المكونات',
            'quantity'               => 'الكمية',
            'uom'                    => 'وحدة القياس',
            'consumption-efficiency' => 'كفاءة الاستهلاك',
            'expected-duration'      => 'المدة المتوقعة',
            'real-duration'          => 'المدة الفعلية',
            'company'                => 'الشركة',
            'state'                  => 'الحالة',
        ],
        'groups' => [
            'state'            => 'الحالة',
            'product'          => 'المنتج',
            'bill-of-material' => 'قائمة المواد',
            'responsible'      => 'المسؤول',
            'deadline'         => 'الموعد النهائي',
        ],

        'actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'تم حذف أمر التصنيع',
                    'body'  => 'تم حذف أمر التصنيع بنجاح.',
                ],

                'not-deletable' => [
                    'heading'      => 'لا يمكن حذف أمر التصنيع',
                    'description'  => 'يمكن حذف أوامر التصنيع في حالة المسودة فقط. هذا الأمر في حالة :state ولديه بالفعل أوامر عمل وحركات مخزون. قم بإلغائه بدلاً من ذلك.',
                    'close'        => 'إغلاق',
                ],

                'failed' => [
                    'title' => 'لا يمكن حذف أمر التصنيع',
                    'body'  => 'أمر التصنيع هذا لا يزال مستخدمًا في سجلات أخرى. قم بإلغائه بدلاً من ذلك.',
                ],
            ],
        ],

        'bulk-actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'تم حذف أوامر التصنيع',
                    'body'  => 'تم حذف أوامر التصنيع المحددة بنجاح.',
                ],

                'not-deletable' => '{1} :count أمر تصنيع ليس مسودة ولم يتم حذفه. قم بإلغائه بدلاً من ذلك.|[2,*] :count أوامر تصنيع ليست مسودات ولم يتم حذفها. قم بإلغائها بدلاً من ذلك.',
                'failed'        => '{1} :count أمر تصنيع لا يزال مستخدمًا في سجلات أخرى ولم يتم حذفه.|[2,*] :count أوامر تصنيع لا تزال مستخدمة في سجلات أخرى ولم يتم حذفها.',
            ],
        ],
    ],

    'infolist' => [
        'sections' => [
            'general' => [
                'title'   => 'عام',
                'entries' => [
                    'product'                  => 'المنتج',
                    'customer'                 => 'العميل',
                    'destination-country'      => 'بلد الوجهة',
                    'scheduled-date'           => 'التاريخ المجدول',
                    'responsible'              => 'المسؤول',
                    'quantity'                 => 'الكمية',
                    'uom'                      => 'وحدة القياس',
                    'bill-of-material'         => 'قائمة المواد',
                    'operation-type'           => 'نوع العملية',
                    'consumption-efficiency'   => 'كفاءة الاستهلاك',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'المكونات',
                'process-note' => 'ستكون المكونات متاحة بعد تكوين عملية التصنيع.',
                'columns'      => [
                    'component' => 'المكون',
                    'quantity'  => 'الكمية',
                    'uom'       => 'وحدة القياس',
                ],
            ],
            'work-orders' => [
                'title'        => 'أوامر العمل',
                'process-note' => 'ستكون أوامر العمل متاحة بعد تكوين عملية التصنيع.',
                'columns'      => [
                    'operation'          => 'العملية',
                    'work-center'        => 'مركز العمل',
                    'product'            => 'المنتج',
                    'quantity-remaining' => 'الكمية المتبقية',
                    'expected-duration'  => 'المدة المتوقعة',
                    'real-duration'      => 'المدة الفعلية',
                    'lot-serial'         => 'رقم الدفعة/التسلسل',
                    'start'              => 'البدء',
                    'end'                => 'الانتهاء',
                ],
            ],
            'by-products' => [
                'title'        => 'المنتجات الثانوية',
                'process-note' => 'ستكون المنتجات الثانوية متاحة بعد تكوين عملية التصنيع.',
                'columns'      => [
                    'product'    => 'المنتج',
                    'to'         => 'إلى',
                    'to-produce' => 'للإنتاج',
                    'uom'        => 'وحدة القياس',
                ],
            ],
            'miscellaneous' => [
                'title'   => 'متفرقات',
                'entries' => [
                    'operation-type'             => 'نوع العملية',
                    'source'                     => 'المصدر',
                    'finished-products-location' => 'موقع المنتجات النهائية',
                    'company'                    => 'الشركة',
                ],
            ],
        ],
    ],

    'pages' => [
        'shared' => [
            'header-actions' => [
                'confirm' => [
                    'label'        => 'تأكيد',
                    'notification' => [
                        'title' => 'تم تأكيد أمر التصنيع',
                    ],
                ],

                'cancel' => [
                    'label'        => 'إلغاء',
                    'notification' => [
                        'title' => 'تم إلغاء أمر التصنيع',
                    ],
                ],
            ],
        ],
    ],
];
