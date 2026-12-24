<?php

return [
    'cloudflare' => [
        'one' => 'Выберите Create Token, затем Create Custom Token.',
        'two' => 'В разделе Permissions добавьте две строки: Zone, DNS, Edit и Zone, Zone, Read.',
        'three' => 'В разделе Zone Resources выберите Include, Specific zone и свой домен. Остальное не меняйте.',
        'token' => 'API-токен',
    ],
    'desec' => [
        'one' => 'Создайте токен без прав управлять токенами и доменами.',
        'two' => 'При желании задайте политики: одну для всего без записи, другую для этого домена с записью.',
        'three' => 'deSEC разрешает около 15 изменений в минуту и 300 в день на домен.',
        'token' => 'Токен',
    ],
    'hetzner' => [
        'one' => 'Откройте проект, в котором находится домен, затем Security, API tokens.',
        'two' => 'Создайте токен с Read & Write. Он действует на весь проект, поэтому надёжнее отдельный проект для домена.',
        'three' => 'Токены старой DNS Console больше не работают.',
        'token' => 'API-токен',
    ],
    'digitalocean' => [
        'one' => 'Выберите Generate New Token.',
        'two' => 'Выберите Custom Scopes и отметьте в domain create, read, update и delete.',
        'three' => 'Токен действует на все домены аккаунта.',
        'token' => 'Токен',
    ],
    'porkbun' => [
        'one' => 'Создайте API-ключ. Если Porkbun даёт выбор, ограничьте его DNS и этим доменом.',
        'two' => 'Включите доступ по API в сведениях о домене.',
        'three' => 'Porkbun хранит записи не меньше 600 секунд.',
        'key' => 'API-ключ',
        'token' => 'Секретный ключ',
    ],
    'ovh' => [
        'one' => 'Для аккаунтов OVHcloud Европа. Войдите и назовите приложение.',
        'two' => 'Добавьте права GET, POST, PUT и DELETE, каждое для /domain/zone/, затем ваш домен и /*.',
        'three' => 'Установите срок действия Unlimited, иначе после его окончания имена перестанут обновляться.',
        'key' => 'Application key',
        'token' => 'Application secret',
        'consumer' => 'Consumer key',
    ],
    'powerdns' => [
        'one' => 'Включите api и webserver в настройках своего авторитативного сервера и задайте api-key.',
        'two' => 'Разрешите адрес этой панели в webserver-allow-from.',
        'three' => 'Ключ может делать на этом сервере всё, поэтому нужен адрес с https. Разрешить http можно только для сервера на этой машине.',
        'url' => 'Адрес API',
        'token' => 'API-ключ',
    ],
];
