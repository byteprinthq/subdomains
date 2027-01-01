<?php

return [
    'cloudflare' => [
        'one' => 'Wähle Create Token, dann Create Custom Token.',
        'two' => 'Füge unter Permissions zwei Zeilen hinzu: Zone, DNS, Edit und Zone, Zone, Read.',
        'three' => 'Wähle unter Zone Resources Include, Specific zone und deine Domain. Der Rest bleibt, wie er ist.',
        'token' => 'API-Token',
    ],
    'desec' => [
        'one' => 'Lege ein Token ohne die Rechte an, Tokens oder Domains zu verwalten.',
        'two' => 'Wenn du magst, gib ihm Richtlinien: eine für alles ohne Schreiben, eine für diese Domain mit Schreiben.',
        'three' => 'deSEC erlaubt je Domain etwa 15 Änderungen in der Minute und 300 am Tag.',
        'token' => 'Token',
    ],
    'hetzner' => [
        'one' => 'Öffne das Projekt, in dem die Domain liegt, dann Security, API tokens.',
        'two' => 'Lege ein Token mit Read & Write an. Es gilt für das ganze Projekt, am sichersten ist also ein eigenes Projekt für die Domain.',
        'three' => 'Tokens der alten DNS Console funktionieren nicht mehr.',
        'token' => 'API-Token',
    ],
    'bunny' => [
        'one' => 'Öffne die Einstellungen deines Kontos, dann API.',
        'two' => 'Kopiere den API-Schlüssel oder lege einen an, der nur DNS-Zonen lesen und ändern darf.',
        'three' => 'Der Hauptschlüssel erreicht alles im Konto, daher ist einer nur für DNS sicherer.',
        'token' => 'API-Schlüssel',
    ],
    'digitalocean' => [
        'one' => 'Wähle Generate New Token.',
        'two' => 'Wähle Custom Scopes und markiere bei domain create, read, update und delete.',
        'three' => 'Das Token gilt für jede Domain im Konto.',
        'token' => 'Token',
    ],
    'porkbun' => [
        'one' => 'Lege einen API-Schlüssel an. Wenn Porkbun dir die Wahl lässt, beschränke ihn auf DNS und auf diese Domain.',
        'two' => 'Schalte in den Details der Domain den API-Zugriff ein.',
        'three' => 'Porkbun hält Einträge mindestens 600 Sekunden.',
        'key' => 'API-Schlüssel',
        'token' => 'Geheimer Schlüssel',
    ],
    'ovh' => [
        'one' => 'Für Konten von OVHcloud Europa. Melde dich an und gib der Anwendung einen Namen.',
        'two' => 'Füge die Rechte GET, POST, PUT und DELETE hinzu, jeweils für /domain/zone/ mit deiner Domain und /* dahinter.',
        'three' => 'Setze die Gültigkeit auf Unlimited, sonst ziehen die Namen nach dem Ablauf nicht mehr mit.',
        'key' => 'Application key',
        'token' => 'Application secret',
        'consumer' => 'Consumer key',
    ],
    'powerdns' => [
        'one' => 'Schalte in den Einstellungen deines Authoritative Servers api und webserver ein und setze einen api-key.',
        'two' => 'Erlaube die Adresse dieses Panels in webserver-allow-from.',
        'three' => 'Der Schlüssel darf auf diesem Server alles, deshalb braucht die Adresse https. Nur für einen Server auf diesem Rechner kannst du http erlauben.',
        'url' => 'Adresse der API',
        'token' => 'API-Schlüssel',
    ],
];
