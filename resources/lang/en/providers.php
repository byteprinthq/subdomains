<?php

return [
    'cloudflare' => [
        'one' => 'Choose Create Token, then Create Custom Token.',
        'two' => 'Under Permissions add two lines: Zone, DNS, Edit and Zone, Zone, Read.',
        'three' => 'Under Zone Resources choose Include, Specific zone and your domain. Leave the rest as it is.',
        'token' => 'API token',
    ],
    'desec' => [
        'one' => 'Create a token without the rights to manage tokens or domains.',
        'two' => 'If you like, give it policies: one for everything without writing, one for this domain with writing.',
        'three' => 'deSEC allows about 15 changes a minute and 300 a day for each domain.',
        'token' => 'Token',
    ],
    'hetzner' => [
        'one' => 'Open the project that holds the domain, then Security, API tokens.',
        'two' => 'Create a token with Read & Write. It counts for the whole project, so a project of its own for the domain is safest.',
        'three' => 'Tokens of the old DNS Console do not work any more.',
        'token' => 'API token',
    ],
    'bunny' => [
        'one' => 'Open the settings of your account, then API.',
        'two' => 'Copy the API key, or create one that may only read and update DNS zones.',
        'three' => 'The main key reaches everything in the account, so one only for DNS is safer.',
        'token' => 'API key',
    ],
    'digitalocean' => [
        'one' => 'Choose Generate New Token.',
        'two' => 'Choose Custom Scopes and under domain mark create, read, update and delete.',
        'three' => 'The token reaches every domain in the account.',
        'token' => 'Token',
    ],
    'porkbun' => [
        'one' => 'Create an API key. If Porkbun lets you choose, limit it to DNS and to this domain.',
        'two' => 'Switch on API access for the domain in its details.',
        'three' => 'Porkbun keeps records for at least 600 seconds.',
        'key' => 'API key',
        'token' => 'Secret key',
    ],
    'ovh' => [
        'one' => 'For accounts of OVHcloud Europe. Sign in and name the application.',
        'two' => 'Add the rights GET, POST, PUT and DELETE, each for /domain/zone/ with your domain and /* behind it.',
        'three' => 'Set the validity to Unlimited, or the names stop following when it runs out.',
        'key' => 'Application key',
        'token' => 'Application secret',
        'consumer' => 'Consumer key',
    ],
    'powerdns' => [
        'one' => 'Switch on api and webserver in the settings of your authoritative server, and set an api-key.',
        'two' => 'Allow the address of this panel in webserver-allow-from.',
        'three' => 'The key may do everything on that server, so the address needs https. Only for a server on this machine can you allow http.',
        'url' => 'Address of the API',
        'token' => 'API key',
    ],
];
