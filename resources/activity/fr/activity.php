<?php

return [
    'server' => [
        'subdomains' => [
            'create' => 'A créé le nom :name pour :address',
            'update' => 'A déplacé le nom :name de :old vers :new',
            'moved' => 'Le nom :name mène maintenant à l’adresse principale :address, la sienne a été retirée',
            'delete' => 'A supprimé le nom :name',
        ],
    ],
    'admin' => [
        'subdomains' => [
            'domain-create' => 'A ajouté le domaine :domain chez :provider',
            'domain-update' => 'A modifié :changed du domaine :domain',
            'domain-delete' => 'A supprimé le domaine :domain avec :count noms',
            'name-delete' => 'A supprimé le nom :name, dont le serveur n’existe plus',
            'take-away' => 'A commencé à retirer tous les enregistrements : :count enregistrements, :names noms',
        ],
    ],
];
