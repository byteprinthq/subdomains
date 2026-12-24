<?php

return [
    'server' => [
        'subdomains' => [
            'create' => 'Made the name :name for :address',
            'update' => 'Moved the name :name from :old to :new',
            'moved' => 'The name :name now leads to the main address :address, its own was taken away',
            'delete' => 'Removed the name :name',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => 'Added the domain :domain at :provider',
            'domain-update' => 'Changed :changed of the domain :domain',
            'domain-delete' => 'Removed the domain :domain with :count names',
            'name-delete' => 'Removed the name :name, whose server is gone',
            'take-away' => 'Began to take all records away: :count records of :names names',
        ],
    ],
];
