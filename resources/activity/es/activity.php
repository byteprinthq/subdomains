<?php

return [
    'server' => [
        'subdomains' => [
            'create' => 'Creó el nombre :name para :address',
            'update' => 'Movió el nombre :name de :old a :new',
            'moved' => 'El nombre :name lleva ahora a la dirección principal :address, la suya se retiró',
            'delete' => 'Quitó el nombre :name',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => 'Añadió el dominio :domain en :provider',
            'domain-update' => 'Cambió :changed del dominio :domain',
            'domain-delete' => 'Quitó el dominio :domain con :count nombres',
            'name-delete' => 'Quitó el nombre :name, cuyo servidor ya no existe',
            'take-away' => 'Empezó a quitar todos los registros: :count registros, :names nombres',
        ],
    ],
];
