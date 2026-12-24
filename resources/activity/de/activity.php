<?php

return [
    'server' => [
        'subdomains' => [
            'create' => 'Namen :name für :address angelegt',
            'update' => 'Namen :name von :old zu :new verschoben',
            'moved' => 'Der Name :name führt jetzt zur Hauptadresse :address, seine eigene wurde entzogen',
            'delete' => 'Namen :name entfernt',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => 'Domain :domain bei :provider hinzugefügt',
            'domain-update' => ':changed der Domain :domain geändert',
            'domain-delete' => 'Domain :domain mit :count Namen entfernt',
            'name-delete' => 'Namen :name entfernt, dessen Server es nicht mehr gibt',
            'take-away' => 'Entfernen aller Einträge begonnen: :count Einträge, :names Namen',
        ],
    ],
];
