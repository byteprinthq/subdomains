<?php

return [
    'cloudflare' => [
        'one' => 'Elige Create Token y luego Create Custom Token.',
        'two' => 'En Permissions añade dos líneas: Zone, DNS, Edit y Zone, Zone, Read.',
        'three' => 'En Zone Resources elige Include, Specific zone y tu dominio. Deja el resto como está.',
        'token' => 'Token de API',
    ],
    'desec' => [
        'one' => 'Crea un token sin permisos para gestionar tokens ni dominios.',
        'two' => 'Si quieres, dale políticas: una para todo sin escritura y otra para este dominio con escritura.',
        'three' => 'deSEC permite unos 15 cambios por minuto y 300 al día para cada dominio.',
        'token' => 'Token',
    ],
    'hetzner' => [
        'one' => 'Abre el proyecto que contiene el dominio y luego Security, API tokens.',
        'two' => 'Crea un token con Read & Write. Vale para todo el proyecto, así que lo más seguro es un proyecto solo para el dominio.',
        'three' => 'Los tokens de la antigua DNS Console ya no funcionan.',
        'token' => 'Token de API',
    ],
    'bunny' => [
        'one' => 'Abre los ajustes de tu cuenta y luego API.',
        'two' => 'Copia la clave API o crea una que solo pueda leer y cambiar zonas DNS.',
        'three' => 'La clave principal llega a todo en la cuenta, así que una solo para DNS es más segura.',
        'token' => 'Clave API',
    ],
    'digitalocean' => [
        'one' => 'Elige Generate New Token.',
        'two' => 'Elige Custom Scopes y marca en domain create, read, update y delete.',
        'three' => 'El token llega a todos los dominios de la cuenta.',
        'token' => 'Token',
    ],
    'porkbun' => [
        'one' => 'Crea una clave de API. Si Porkbun te deja elegir, limítala a DNS y a este dominio.',
        'two' => 'Activa el acceso por API en los detalles del dominio.',
        'three' => 'Porkbun mantiene los registros al menos 600 segundos.',
        'key' => 'Clave de API',
        'token' => 'Clave secreta',
    ],
    'ovh' => [
        'one' => 'Para cuentas de OVHcloud Europa. Inicia sesión y ponle nombre a la aplicación.',
        'two' => 'Añade los permisos GET, POST, PUT y DELETE, cada uno para /domain/zone/ con tu dominio y /* detrás.',
        'three' => 'Pon la validez en Unlimited, o los nombres dejarán de actualizarse cuando caduque.',
        'key' => 'Application key',
        'token' => 'Application secret',
        'consumer' => 'Consumer key',
    ],
    'powerdns' => [
        'one' => 'Activa api y webserver en los ajustes de tu servidor autoritativo y define una api-key.',
        'two' => 'Permite la dirección de este panel en webserver-allow-from.',
        'three' => 'La clave puede hacer de todo en ese servidor, así que la dirección necesita https. Solo puedes permitir http para un servidor en esta máquina.',
        'url' => 'Dirección de la API',
        'token' => 'Clave de API',
    ],
];
