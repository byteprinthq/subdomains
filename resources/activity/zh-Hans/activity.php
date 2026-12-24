<?php

return [
    'server' => [
        'subdomains' => [
            'create' => '为 :address 创建了名称 :name',
            'update' => '将名称 :name 从 :old 移至 :new',
            'moved' => '名称 :name 现在指向主地址 :address，它原来的地址已被收回',
            'delete' => '移除了名称 :name',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => '添加了 :provider 的域名 :domain',
            'domain-update' => '更改了域名 :domain 的 :changed',
            'domain-delete' => '移除了域名 :domain 及其 :count 个名称',
            'name-delete' => '移除了名称 :name，其服务器已不存在',
            'take-away' => '开始移除所有记录：:count 条记录，:names 个名称',
        ],
    ],
];
