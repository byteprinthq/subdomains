<?php

// The parts that need no provider: names, addresses, games, answers of name servers. php units.php <folder of the extension>
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Pterodactyl\Models\Allocation;
use Subdomains\Address;
use Subdomains\Domain;
use Subdomains\Kind;
use Subdomains\Label;
use Subdomains\Lookup;
use Subdomains\Refused;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$at = rtrim($argv[1] ?? dirname(__DIR__), '/').'/php/';
spl_autoload_register(fn (string $class) => str_starts_with($class, 'Subdomains\\') && is_file($file = $at.str_replace('\\', '/', substr($class, 11)).'.php') ? require $file : null, prepend: true);

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$domain = fn (array $rules = []): Domain => new Domain(['name' => 'games.test', 'rules' => $rules + Domain::RULES]);
$read = function (string $typed, array $rules = []) use ($domain): string {
    try {
        return Label::read($typed, $domain($rules));
    } catch (Refused $no) {
        return '! '.$no->reason;
    }
};

foreach ([
    ['survival', 'survival'], ['  SurVival ', 'survival'], ['my-server-2', 'my-server-2'], ['123', '123'],
    ['', '! empty'], ['a.b', '! dot'], ['survival.games.test', '! dot'], ['ab', '! short'], [str_repeat('a', 33), '! long'],
    ['-abc', '! hyphen'], ['abc-', '! hyphen'], ['ab_c', '! letters'], ['a b c', '! letters'], ["abc\n", 'abc'], ["ab\nc", '! letters'], ["ab\0c", '! letters'], ['a*c', '! letters'], ['@@@', '! letters'], ['a/b/c', '! letters'],
    ['xn--mnchen-3ya', '! coded'], ['ab--cd', '! coded'], ['müller', '! letters'], ['سيرفر', '! letters'],
    ['www', '! blocked'], ['Admin', '! blocked'], ['node3', '! blocked'], ['ad-min', '! blocked'], ['4dm1n', '! blocked'], ['mail2', '! blocked'], ['mailbox', 'mailbox'], ['webster', 'webster'],
] as [$typed, $want]) {
    $is("name $typed", $want, $read($typed));
}
$world = ['international' => true];
foreach ([['müller', 'xn--mller-kva'], ['MÜLLER', 'xn--mller-kva'], ['سيرفر', 'xn--mgby1ddr'], ['сервер', 'сервер'], ['服务器', null], ['ab_c', '! signs'], ['a b c', '! signs'], ['abс', '! mixed'], ['pаypal', '! mixed'], ["a\u{200b}bc", null], ['😀😀😀', '! signs'], [str_repeat('ü', 32), null], [str_repeat('سر', 40), '! long']] as [$typed, $want]) {
    $got = $read($typed, $world);
    if ($want === null) {
        // Only that it neither fails nor makes something DNS cannot hold.
        $is("name $typed fits", true, str_starts_with($got, '! ') || (strlen($got) <= 63 && preg_match('/^[a-z0-9-]+$/', $got) === 1));
    } elseif (in_array($typed, ['سيرفر', 'сервер'], true)) {
        $is("$typed there and back", $typed, Label::shown($got));
    } else {
        $is("name $typed", $want, $got);
    }
}
$is('too long only in DNS', '! long_code', $read('абвгдежзиклмнопрстуфхцчшщэюяабвгдежзиклмнопрстуфхцчшщэюя', ['max' => 63] + $world));
$is('own word', '! blocked', $read('mybadname', ['blocked' => ['*bad*']]));
$is('own word, disguised', '! blocked', $read('my-b4d', ['blocked' => ['*bad*']]));
$is('own word, whole', 'badly', $read('badly', ['blocked' => ['bad']]));
$is('list off', 'admin', $read('admin', ['ready' => false]));
$is('own rule', '! pattern', $read('server1x', ['pattern' => '[a-z]+[0-9]*']));
$is('own rule fits whole', 'castle12', $read('castle12', ['pattern' => '[a-z]+[0-9]*']));
$is('own rule with a slash', '! pattern', $read('server', ['pattern' => 'a/b']));

$words = fn (string $text): string => implode(' ', array_map(fn (array $one): string => implode(':', $one), Address::read($text)));
foreach ([
    ['8.8.4.4', 'A:8.8.4.4'], ['2606:4700::1', 'AAAA:2606:4700::1'], ['[2606:4700::1]', 'AAAA:2606:4700::1'], ['8.8.4.4, 2606:4700::1', 'A:8.8.4.4 AAAA:2606:4700::1'], ['8.8.4.4,8.8.4.4', 'A:8.8.4.4'],
    ['node1.example.com', 'CNAME:node1.example.com'], ['Node1.Example.com.', 'CNAME:node1.example.com'],
    ['', ''], ['0.0.0.0', ''], ['127.0.0.1', ''], ['10.1.2.3', ''], ['192.168.1.5', ''], ['172.18.0.1', ''], ['100.64.3.1', ''], ['100.128.3.1', 'A:100.128.3.1'], ['169.254.1.1', ''], ['::1', ''], ['fd00::1', ''], ['fe80::1', ''], ['::', ''],
    ['localhost', ''], ['node.local', ''], ['node.lan', ''], ['Main address', ''], ['999.1.1.1', ''], ['http://example.com', ''], ['example.com:25565', ''],
] as [$text, $want]) {
    $is("address $text", $want, $words($text));
}
$way = fn (string $ip, ?string $alias): array => Address::of((new Allocation)->forceFill(['ip' => $ip, 'ip_alias' => $alias, 'node_id' => 4]), $domain(['targets' => [4 => 'node.example.com']]));
$is('alias first', [['CNAME', 'play.example.com']], $way('8.8.4.4', 'play.example.com'));
$is('alias that is a remark', [['A', '8.8.4.4']], $way('8.8.4.4', 'Frankfurt'));
$is('private, so the node', [['CNAME', 'node.example.com']], $way('10.0.0.4', null));
$is('no address at all', [], Address::of(null, $domain()));

foreach ([['Paper', 'minecraft'], ['Forge Minecraft', 'minecraft'], ['NeoForge', 'minecraft'], ['Velocity', 'minecraft'], ['Vanilla Bedrock', 'bedrock'], ['PocketMine-MP', 'bedrock'], ['Teamspeak3 Server', 'teamspeak'], ['Mumble Server', 'mumble'], ['FiveM', 'fivem'], ['Factorio', 'factorio'], ['Rust', 'rust'], ['Rust Staging', 'rust'], ['Trusty', 'other'], ['Newspaper', 'other'], ['Test game', 'other']] as [$name, $want]) {
    $is("egg $name", $want, Kind::guess($name, [], ''));
}
$is('egg with a licence', 'minecraft', Kind::guess('My pack', ['eula'], ''));
foreach (['bedrock', 'rust', 'other'] as $id) {
    $is("$id has no service", null, Kind::all()[$id]->service);
}

// Broken answers of a name server end in "nothing useful", never in an error or an endless loop.
$ask = Lookup::question(7, 'survival.games.test', 1);
$answer = "\0\7\x84\0\0\1\0\1\0\0\0\0".substr($ask, 12)."\xc0\x0c\0\1\0\1\0\0\1\x2c\0\4\x08\x08\x04\x04";
$is('answer', ['8.8.4.4'], Lookup::read($answer, 7, 1));
$is('answer to somebody else', null, Lookup::read($answer, 8, 1));
$is('loop', true, in_array(Lookup::read("\0\7\x84\0\0\1\0\1\0\0\0\0\xc0\x0c\0\1\0\1\xc0\x0c\0\1\0\1\0\0\1\x2c\0\4\x08\x08\x04\x04", 7, 1), [null, [], ['8.8.4.4']], true));
mt_srand(5);
for ($n = 0; $n < 3000; $n++) {
    $broken = substr($answer, 0, mt_rand(0, strlen($answer)));
    for ($k = mt_rand(0, 4); $k > 0 && $broken !== ''; $k--) {
        $broken[mt_rand(0, strlen($broken) - 1)] = chr(mt_rand(0, 255));
    }
    Lookup::read($broken, 7, [1, 5, 28, 33][$n % 4]);
}
$is('3000 broken answers', true, true);

// A domain without its keys, as after a copy of the database: an answer that we have words for, and nobody is asked.
foreach (Subdomains\Providers\Provider::ALL as $id => $class) {
    foreach (['none' => [], 'empty' => array_map(fn (): string => '', $class::FIELDS)] as $kind => $keys) {
        try {
            (new $class($keys))->zone('example.com');
            $got = 'nothing';
        } catch (Throwable $thrown) {
            $got = $thrown instanceof Subdomains\Trouble ? $thrown->why : $thrown::class.' '.$thrown->getMessage();
        }
        $is("$id, keys: $kind", 'key', $got);
    }
}

echo "$asked questions, ", $wrong ? "$wrong wrong" : 'all right', "\n";
exit($wrong ? 1 : 0);
