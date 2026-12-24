<?php

return [
    'server' => [
        'subdomains' => [
            'create' => 'أنشأ الاسم :name للعنوان :address',
            'update' => 'نقل الاسم :name من :old إلى :new',
            'moved' => 'أصبح الاسم :name يؤدي إلى العنوان الرئيسي :address بعد سحب عنوانه',
            'delete' => 'أزال الاسم :name',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => 'أضاف النطاق :domain لدى :provider',
            'domain-update' => 'غيّر :changed في النطاق :domain',
            'domain-delete' => 'أزال النطاق :domain، وعدد أسمائه :count',
            'name-delete' => 'أزال الاسم :name بعد حذف خادمه',
            'take-away' => 'بدأ إزالة كل السجلات: السجلات :count، الأسماء :names',
        ],
    ],
];
