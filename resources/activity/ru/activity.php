<?php

return [
    'server' => [
        'subdomains' => [
            'create' => 'Создано имя :name для :address',
            'update' => 'Имя :name перенесено с :old на :new',
            'moved' => 'Имя :name теперь ведёт на основной адрес :address, прежний адрес отозван',
            'delete' => 'Удалено имя :name',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => 'Добавлен домен :domain у :provider',
            'domain-update' => 'Изменено в домене :domain: :changed',
            'domain-delete' => 'Удалён домен :domain, имён: :count',
            'name-delete' => 'Удалено имя :name, сервера которого больше нет',
            'take-away' => 'Начато удаление всех записей: записей :count, имён :names',
        ],
    ],
];
