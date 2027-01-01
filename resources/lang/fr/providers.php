<?php

return [
    'cloudflare' => [
        'one' => 'Choisissez Create Token, puis Create Custom Token.',
        'two' => 'Sous Permissions, ajoutez deux lignes : Zone, DNS, Edit et Zone, Zone, Read.',
        'three' => 'Sous Zone Resources, choisissez Include, Specific zone et votre domaine. Laissez le reste tel quel.',
        'token' => 'Jeton API',
    ],
    'desec' => [
        'one' => 'Créez un jeton sans les droits de gérer les jetons ou les domaines.',
        'two' => 'Si vous voulez, donnez-lui des règles : une pour tout sans écriture, une pour ce domaine avec écriture.',
        'three' => 'deSEC autorise environ 15 changements par minute et 300 par jour pour chaque domaine.',
        'token' => 'Jeton',
    ],
    'hetzner' => [
        'one' => 'Ouvrez le projet qui contient le domaine, puis Security, API tokens.',
        'two' => 'Créez un jeton avec Read & Write. Il vaut pour tout le projet, le plus sûr est donc un projet réservé au domaine.',
        'three' => 'Les jetons de l’ancienne DNS Console ne fonctionnent plus.',
        'token' => 'Jeton API',
    ],
    'bunny' => [
        'one' => 'Ouvrez les réglages de votre compte, puis API.',
        'two' => 'Copiez la clé API, ou créez-en une qui ne peut que lire et modifier les zones DNS.',
        'three' => 'La clé principale donne accès à tout le compte : une clé réservée au DNS est plus sûre.',
        'token' => 'Clé API',
    ],
    'digitalocean' => [
        'one' => 'Choisissez Generate New Token.',
        'two' => 'Choisissez Custom Scopes et cochez sous domain create, read, update et delete.',
        'three' => 'Le jeton atteint tous les domaines du compte.',
        'token' => 'Jeton',
    ],
    'porkbun' => [
        'one' => 'Créez une clé API. Si Porkbun vous laisse le choix, limitez-la au DNS et à ce domaine.',
        'two' => 'Activez l’accès API dans les détails du domaine.',
        'three' => 'Porkbun garde les enregistrements au moins 600 secondes.',
        'key' => 'Clé API',
        'token' => 'Clé secrète',
    ],
    'ovh' => [
        'one' => 'Pour les comptes d’OVHcloud Europe. Connectez-vous et nommez l’application.',
        'two' => 'Ajoutez les droits GET, POST, PUT et DELETE, chacun pour /domain/zone/ suivi de votre domaine et de /*.',
        'three' => 'Réglez la validité sur Unlimited, sinon les noms ne suivent plus après son expiration.',
        'key' => 'Application key',
        'token' => 'Application secret',
        'consumer' => 'Consumer key',
    ],
    'powerdns' => [
        'one' => 'Activez api et webserver dans les réglages de votre serveur faisant autorité et définissez une api-key.',
        'two' => 'Autorisez l’adresse de ce panel dans webserver-allow-from.',
        'three' => 'La clé peut tout faire sur ce serveur, il faut donc une adresse en https. Le http ne peut être autorisé que pour un serveur sur cette machine.',
        'url' => 'Adresse de l’API',
        'token' => 'Clé API',
    ],
];
