<?php

return [
    'cloudflare' => [
        'one' => 'اختر Create Token ثم Create Custom Token.',
        'two' => 'أضف تحت Permissions سطرين: Zone ثم DNS ثم Edit، وZone ثم Zone ثم Read.',
        'three' => 'اختر تحت Zone Resources الخيار Include ثم Specific zone ثم نطاقك. اترك الباقي كما هو.',
        'token' => 'رمز API',
    ],
    'desec' => [
        'one' => 'أنشئ رمزًا دون صلاحيات إدارة الرموز أو النطاقات.',
        'two' => 'يمكنك إضافة سياستين: واحدة لكل شيء دون كتابة، وأخرى لهذا النطاق مع الكتابة.',
        'three' => 'يسمح deSEC بنحو 15 تغييرًا في الدقيقة و300 في اليوم لكل نطاق.',
        'token' => 'الرمز',
    ],
    'hetzner' => [
        'one' => 'افتح المشروع الذي يضم النطاق ثم Security ثم API tokens.',
        'two' => 'أنشئ رمزًا بصلاحية Read & Write. يشمل الرمز المشروع كله، لذلك فالأكثر أمانًا مشروع خاص بالنطاق.',
        'three' => 'لم تعد رموز DNS Console القديمة تعمل.',
        'token' => 'رمز API',
    ],
    'digitalocean' => [
        'one' => 'اختر Generate New Token.',
        'two' => 'اختر Custom Scopes وحدد تحت domain الخيارات create وread وupdate وdelete.',
        'three' => 'يشمل الرمز كل نطاقات الحساب.',
        'token' => 'الرمز',
    ],
    'porkbun' => [
        'one' => 'أنشئ مفتاح API. إن أتاح Porkbun الاختيار فاقصره على DNS وعلى هذا النطاق.',
        'two' => 'فعّل الوصول عبر API في تفاصيل النطاق.',
        'three' => 'يحتفظ Porkbun بالسجلات 600 ثانية على الأقل.',
        'key' => 'مفتاح API',
        'token' => 'المفتاح السري',
    ],
    'ovh' => [
        'one' => 'لحسابات OVHcloud في أوروبا. سجّل الدخول وسمِّ التطبيق.',
        'two' => 'أضف الصلاحيات GET وPOST وPUT وDELETE، كل منها للمسار /domain/zone/ يليه نطاقك ثم /*.',
        'three' => 'اضبط مدة الصلاحية على Unlimited، وإلا توقفت الأسماء عن التحديث عند انتهائها.',
        'key' => 'مفتاح التطبيق',
        'token' => 'سر التطبيق',
        'consumer' => 'مفتاح المستهلك',
    ],
    'powerdns' => [
        'one' => 'فعّل api وwebserver في إعدادات خادم الأسماء لديك واضبط api-key.',
        'two' => 'اسمح بعنوان هذه اللوحة في webserver-allow-from.',
        'three' => 'يحق للمفتاح فعل كل شيء على ذلك الخادم، لذا يجب أن يكون العنوان عبر https. لا يمكنك السماح باستخدام http إلا لخادم على هذا الجهاز.',
        'url' => 'عنوان الواجهة البرمجية',
        'token' => 'مفتاح API',
    ],
];
