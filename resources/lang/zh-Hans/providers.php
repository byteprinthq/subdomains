<?php

return [
    'cloudflare' => [
        'one' => '选择 Create Token，然后选择 Create Custom Token。',
        'two' => '在 Permissions 下添加两行：Zone、DNS、Edit 和 Zone、Zone、Read。',
        'three' => '在 Zone Resources 下选择 Include、Specific zone 和你的域名。其余保持不变。',
        'token' => 'API 令牌',
    ],
    'desec' => [
        'one' => '创建一个没有管理令牌或域名权限的令牌。',
        'two' => '可以为它设置策略：一条适用于全部且不可写，一条适用于此域名且可写。',
        'three' => 'deSEC 对每个域名允许每分钟约 15 次、每天 300 次更改。',
        'token' => '令牌',
    ],
    'hetzner' => [
        'one' => '打开包含该域名的项目，然后进入 Security、API tokens。',
        'two' => '创建具有 Read & Write 权限的令牌。它对整个项目有效，因此最好为域名单独建一个项目。',
        'three' => '旧版 DNS Console 的令牌已不能使用。',
        'token' => 'API 令牌',
    ],
    'bunny' => [
        'one' => '打开账户设置，然后选择 API。',
        'two' => '复制 API 密钥，或创建一个只能读取和更新 DNS 区域的密钥。',
        'three' => '主密钥可以访问账户中的所有内容，因此仅用于 DNS 的密钥更安全。',
        'token' => 'API 密钥',
    ],
    'digitalocean' => [
        'one' => '选择 Generate New Token。',
        'two' => '选择 Custom Scopes，并在 domain 下勾选 create、read、update 和 delete。',
        'three' => '该令牌可以访问账户中的所有域名。',
        'token' => '令牌',
    ],
    'porkbun' => [
        'one' => '创建 API 密钥。如果 Porkbun 允许选择，请将其限制为 DNS 和此域名。',
        'two' => '在域名详情中开启 API 访问。',
        'three' => 'Porkbun 的记录至少保留 600 秒。',
        'key' => 'API 密钥',
        'token' => '私密密钥',
    ],
    'ovh' => [
        'one' => '适用于 OVHcloud 欧洲账户。登录并为应用命名。',
        'two' => '添加 GET、POST、PUT 和 DELETE 权限，每项的路径都是 /domain/zone/ 加上你的域名和 /*。',
        'three' => '将有效期设为 Unlimited，否则过期后名称将不再更新。',
        'key' => 'Application key',
        'token' => 'Application secret',
        'consumer' => 'Consumer key',
    ],
    'powerdns' => [
        'one' => '在权威服务器的设置中开启 api 和 webserver，并设置 api-key。',
        'two' => '在 webserver-allow-from 中允许此面板的地址。',
        'three' => '该密钥可以在那台服务器上执行任何操作，因此地址必须使用 https。只有服务器就在本机时才能允许 http。',
        'url' => 'API 地址',
        'token' => 'API 密钥',
    ],
];
