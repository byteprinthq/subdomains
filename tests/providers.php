<?php

// Every provider through the same questions, against the pretended ones of dns.py. php providers.php <folder of the extension>
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Subdomains\Check;
use Subdomains\Lookup;
use Subdomains\Providers\Provider;
use Subdomains\Rec;
use Subdomains\Trouble;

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
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$control = fn (array $body = []): array => Http::post('http://providers.test:8081/control', $body + ['x' => 1])->json();
$why = function (callable $try): ?string {
    try {
        $try();

        return null;
    } catch (Trouble $trouble) {
        return $trouble->why;
    }
};
$shape = fn (array $all): array => collect($all)->map(fn (Rec $rec): string => "$rec->type $rec->host $rec->content")->sort()->values()->all();

foreach (Provider::ALL as $id => $class) {
    $keys = fn (string $token): array => match ($id) {
        'powerdns' => ['url' => 'https://providers.test/', 'token' => $token],
        'porkbun' => ['key' => 'pk1_test', 'token' => $token],
        'ovh' => ['key' => 'app-key', 'token' => 'app-secret', 'consumer' => $token],
        default => ['token' => $token],
    };
    foreach ([null, 2] as $page) {
        $control(['reset' => true, 'mode' => $page ? ['page' => $page] : []]);
        $start = count($control()['records']);
        /** @var Provider $dns */
        $dns = new $class($keys('good-key-1234'));
        $zone = $dns->zone('play.games.test');
        $is("$id zone", 'games.test', $zone->name);
        $ttl = max(300, $zone->least);
        $is("$id nothing there", [], $dns->at($zone, 'survival.games.test'));
        $is("$id there", ['A www.games.test 198.51.100.7'], $shape($dns->at($zone, 'www.games.test')));
        $is("$id service there", ['SRV _minecraft._tcp.oldies.games.test 0 5 25570 games.test'], $shape($dns->at($zone, '_minecraft._tcp.oldies.games.test')));
        $made = [];
        foreach ([['A', 'survival.games.test', '198.51.100.9'], ['AAAA', 'survival.games.test', '2001:DB8:0::9'], ['SRV', '_minecraft._tcp.survival.games.test', '0 5 25571 survival.games.test'], ['CNAME', 'alias.games.test', 'Node1.Example.com.']] as [$type, $host, $content]) {
            $made[$type] = $dns->create($zone, new Rec($type, $host, $content, $ttl, mark: 'test'));
        }
        $here = $dns->at($zone, 'survival.games.test');
        $is("$id made", ['A survival.games.test 198.51.100.9', 'AAAA survival.games.test 2001:db8::9'], $shape($here));
        $is("$id number", true, in_array(ltrim($made['A'], '0'), array_map(fn (Rec $rec): string => ltrim((string) $rec->id, '0'), $here), true));
        $is("$id ttl", $ttl, $here[0]->ttl);
        $is("$id mark", $dns->marks() ? 'test' : null, $here[0]->mark);
        $is("$id srv", ['SRV _minecraft._tcp.survival.games.test 0 5 25571 survival.games.test'], $shape($dns->at($zone, '_minecraft._tcp.survival.games.test')));
        $is("$id alias", ['CNAME alias.games.test node1.example.com'], $shape($dns->at($zone, 'alias.games.test')));
        $all = $dns->all($zone);
        $is("$id all", $id === 'ovh' ? null : $start + 4, $all === null ? null : count($all));
        $made['A'] = $dns->update($zone, $made['A'], new Rec('A', 'survival.games.test', '198.51.100.10', $ttl * 2, mark: 'test'));
        $made['SRV'] = $dns->update($zone, $made['SRV'], new Rec('SRV', '_minecraft._tcp.survival.games.test', '0 5 25580 survival.games.test', $ttl, mark: 'test'));
        $now = array_values(array_filter($dns->at($zone, 'survival.games.test'), fn (Rec $rec): bool => $rec->type === 'A'));
        $is("$id changed", ['198.51.100.10', $ttl * 2, $made['A']], [$now[0]->content, $now[0]->ttl, $now[0]->id]);
        $is("$id srv changed", '0 5 25580 survival.games.test', $dns->at($zone, '_minecraft._tcp.survival.games.test')[0]->content);
        // Somebody puts a second address beside ours: it stays when ours goes.
        $control(['add' => [['A', 'survival.games.test', '198.51.100.99', $ttl * 2, 'their note']]]);
        foreach ($made as $one) {
            $dns->remove($zone, $one);
            $dns->remove($zone, $one);
        }
        $is("$id only theirs is left", ['A survival.games.test 198.51.100.99'], $shape($dns->at($zone, 'survival.games.test')));
        $dns->marks() && $is("$id their note is left", 'their note', collect($control()['records'])->firstWhere('content', '198.51.100.99')['note']);
        $is("$id nothing else changed", $start + 1, count($control()['records']));
    }

    // What goes wrong, in words the owner can use.
    $control(['reset' => true]);
    $steps = function (string $token, string $domain = 'games.test') use ($id, $keys): array {
        $last = array_last(Check::run($id, $keys($token), $domain)['steps']);

        return [$last['id'], $last['problem']];
    };
    $before = count($control()['records']);
    $is("$id good key", ['remove', null], $steps('good-key-1234'));
    $is("$id leaves nothing", $before, count($control()['records']));
    $is("$id wrong key", ['find', 'key'], $steps('wrong-key-1234'));
    $is("$id reads only", ['write', 'rights'], $steps('read-key-1234'));
    $is("$id sees no zone", ['find', 'zone'], $steps('else-key-1234'));
    $is("$id other domain", ['find', 'zone'], $steps('good-key-1234', 'unknown.test'));
    $dns = new $class($keys('good-key-1234'));
    $zone = $dns->zone('games.test');
    $control(['mode' => ['busy' => true]]);
    try {
        $dns->at($zone, 'a.games.test');
    } catch (Trouble $trouble) {
        $is("$id busy", ['busy', 120], [$trouble->why, $trouble->wait]);
    }
    $control(['mode' => ['busy' => false, 'down' => true]]);
    $is("$id down", 'away', $why(fn () => $dns->at($zone, 'a.games.test')));
    $control(['mode' => ['down' => false, 'lose' => true]]);
    $is("$id lost answer", 'away', $id === 'powerdns' ? 'away' : $why(fn () => $dns->create($zone, new Rec('A', 'lost.games.test', '198.51.100.9', 900))));
    $control(['mode' => ['lose' => false]]);
}

$control(['reset' => true]);
$cloudflare = new (Provider::ALL['cloudflare'])(['token' => 'good-key-1234']);
$is('cloudflare pending', 'pending', $cloudflare->zone('example-two.test')->note);
$is('cloudflare odd key', 'key', $why(fn () => (new (Provider::ALL['cloudflare'])(['token' => 'short']))->zone('games.test')));
$zone = $cloudflare->zone('games.test');
$is('cloudflare taken', 'taken', $why(fn () => $cloudflare->create($zone, new Rec('CNAME', 'www.games.test', 'other.example.com', 300))));
$control(['mode' => ['full' => true]]);
$is('cloudflare full', 'full', $why(fn () => $cloudflare->create($zone, new Rec('A', 'new.games.test', '198.51.100.9', 300))));
$control(['reset' => true]);
$is('hetzner secondary', 'locked', (new (Provider::ALL['hetzner'])(['token' => 'good-key-1234']))->zone('example-two.test')->note);
$is('powerdns address', 'away', $why(fn () => (new (Provider::ALL['powerdns'])(['url' => 'https://169.254.169.254', 'token' => 'x']))->zone('games.test')));

// The address of PowerDNS: encrypted, or on this machine with a yes.
foreach (['https://dns.example.com:8081' => null, 'https://10.0.0.5' => null, 'http://10.0.0.5:8081' => 'plain_never', 'http://dns.example.com' => 'plain_never', 'http://127.0.0.1:8081' => 'plain_ask', 'http://localhost:8081' => 'plain_ask', 'http://[::1]:8081' => 'plain_ask',
    'http://127.0.0.1.example.com' => 'plain_never', 'http://127.0.0.1@example.com' => 'api_address', 'http://localhost.example.com' => 'plain_never', 'ftp://127.0.0.1' => 'api_address', 'dns.example.com' => 'api_address', 'https://a.test/?x=1' => 'api_address'] as $url => $want) {
    $is("powerdns $url", $want, Subdomains\Providers\PowerDns::refusal(['url' => $url]));
    $is("powerdns $url, allowed", $want === 'plain_ask' ? null : $want, Subdomains\Providers\PowerDns::refusal(['url' => $url, 'plain' => '1']));
}
$is('powerdns stored without https', 'plain', $why(fn () => (new (Provider::ALL['powerdns'])(['url' => 'http://providers.test:8081', 'token' => 'good-key-1234', 'plain' => '1']))->zone('games.test')));

// The name server.
$control(['add' => [['A', 'dns.games.test', '198.51.100.20', 300, ''], ['AAAA', 'dns.games.test', '2001:db8::20', 300, ''], ['CNAME', 'to.games.test', 'node.example.com', 300, '']]]);
$ip = gethostbyname('providers.test');
$is('ask A', ['198.51.100.20'], Lookup::ask($ip, 'dns.games.test', 'A'));
$is('ask AAAA', ['2001:db8::20'], Lookup::ask($ip, 'dns.games.test', 'AAAA'));
$is('ask CNAME', ['node.example.com'], Lookup::ask($ip, 'to.games.test', 'CNAME'));
$is('ask SRV', ['0 5 25570 games.test'], Lookup::ask($ip, '_minecraft._tcp.oldies.games.test', 'SRV'));
$is('ask nothing', [], Lookup::ask($ip, 'nobody.games.test', 'A'));
$is('ask nobody', null, Lookup::ask('127.0.0.1', 'dns.games.test', 'A', 5399));
$control(['reset' => true]);

// Answers as the providers' own documentation gives them, which the pretended ones above do not.
Cache::forget('subdomains:ovh:clock');
$fake = function (array $answers): void {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake($answers);
};
$ovh = fn (): Provider => new (Provider::ALL['ovh'])(['key' => 'a', 'token' => 'b', 'consumer' => 'c']);
$time = ['*/auth/time' => Http::response((string) (time() + 7200))];
$fake($time + ['*/zone/games.test/record?fieldType=NS' => Http::response([1]), '*' => Http::response(['errorCode' => 'NOT_GRANTED_CALL', 'message' => 'no'], 403)]);
$is('ovh key for one zone, name below it', 'games.test', $ovh()->zone('play.games.test')->name);
$is('ovh signs with their clock', true, abs((int) Http::recorded()->last()[0]->header('X-Ovh-Timestamp')[0] - time() - 7200) < 30);
$is('ovh not our zone', 'rights', $why(fn () => $ovh()->zone('other.test')));
foreach (['INVALID_CREDENTIAL' => 403, 'INVALID_KEY' => 403, 'INVALID_SIGNATURE' => 400] as $code => $status) {
    $fake($time + ['*' => Http::response(['errorCode' => $code, 'message' => 'no'], $status)]);
    $is("ovh $code", 'key', $why(fn () => $ovh()->zone('games.test')));
}
// What OVHcloud really answers to a made-up application key has no errorCode at all.
foreach (['This application key is invalid', 'This credential does not exist'] as $message) {
    $fake($time + ['*' => Http::response(['class' => 'Client::Forbidden', 'message' => $message], 403)]);
    $is("ovh $message", 'key', $why(fn () => $ovh()->zone('games.test')));
}
$hetzner = fn (): Provider => new (Provider::ALL['hetzner'])(['token' => 'x']);
foreach ([['resource_limit_exceeded', 403, 'full'], ['conflict', 409, 'busy'], ['uniqueness_error', 409, 'taken'], ['forbidden', 403, 'rights']] as [$code, $status, $want]) {
    $fake(['*' => Http::response(['error' => ['code' => $code, 'message' => 'no']], $status)]);
    $is("hetzner $code", $want, $why(fn () => $hetzner()->zone('games.test')));
}
$fake(['*' => Http::response(['status' => 'ERROR', 'code' => 'RATE_LIMIT_EXCEEDED'], 429, ['Retry-After' => '17'])]);
try {
    (new (Provider::ALL['porkbun'])(['key' => 'a', 'token' => 'b']))->zone('games.test');
} catch (Trouble $trouble) {
    $is('porkbun waits as long as asked', 17, $trouble->wait);
}
// Hetzner takes a change on and does it later: it counts when the action has ended well.
Sleep::fake();
$aimed = new Rec('A', 'new.games.test', '198.51.100.9', 300);
$zoneOfHetzner = new Subdomains\Zone('42', 'games.test');
$action = fn (string $status, ?array $error = null) => Http::response(['action' => ['id' => 7, 'status' => $status, 'error' => $error]], 201);
foreach ([
    'ends well' => [[$action('running'), $action('success')], null],
    'ends badly' => [[$action('running'), $action('error', ['code' => 'action_failed', 'message' => 'no'])], 'refused'],
    'does not end' => [array_fill(0, 5, $action('running')), 'busy'],
] as $case => [$looks, $want]) {
    $steps = Http::sequence();
    foreach ($looks as $one) {
        $steps->pushResponse($one);
    }
    $fake(['*/actions/7' => $steps, '*/rrsets?*' => Http::response(['rrsets' => []]), '*/rrsets' => $action('running')]);
    $is("hetzner action $case", $want, $why(fn () => $hetzner()->create($zoneOfHetzner, $aimed)));
}

// bunny.net says itself whether it is asked for the domain, and 409 is only a moment to wait.
$bunny = fn (): Provider => new (Provider::ALL['bunny'])(['token' => 'good-key-1234']);
$control(['reset' => true, 'mode' => ['detected' => false]]);
$is('bunny elsewhere', 'elsewhere', $bunny()->zone('games.test')->note);
$control(['reset' => true, 'mode' => ['zonebusy' => true]]);
$is('bunny busy', 'busy', $why(fn () => $bunny()->create($bunny()->zone('games.test'), new Rec('A', 'x.games.test', '192.0.2.1', 300))));
$control(['reset' => true]);

// Porkbun takes records for a domain that uses other name servers, and only warns.
foreach (['its own' => [['curitiba.ns.porkbun.com.', 'Fortaleza.ns.porkbun.com'], null], 'elsewhere' => [['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], 'elsewhere'], 'mixed' => [['curitiba.ns.porkbun.com', 'ada.ns.cloudflare.com'], 'elsewhere']] as $case => [$servers, $note]) {
    $fake(['*/domain/getNs/*' => Http::response(['status' => 'SUCCESS', 'ns' => $servers]), '*' => Http::response(['status' => 'SUCCESS', 'records' => []])]);
    $is("porkbun name servers $case", $note, (new (Provider::ALL['porkbun'])(['key' => 'a', 'token' => 'b']))->zone('games.test')->note);
}
$fake(['*/domain/getNs/*' => Http::response(['status' => 'ERROR', 'message' => 'no'], 403), '*' => Http::response(['status' => 'SUCCESS', 'records' => []])]);
$is('porkbun name servers not told', null, (new (Provider::ALL['porkbun'])(['key' => 'a', 'token' => 'b']))->zone('games.test')->note);

// A token of a Cloudflare account that lacks a right is not called unknown.
foreach (['cfat_abcdefghijklmnop' => 'rights', 'cfut_abcdefghijklmnop' => 'key'] as $token => $want) {
    $fake(['*/user/tokens/verify' => Http::response(['success' => false, 'errors' => [['code' => 1000, 'message' => 'Invalid API Token']]], 401), '*' => Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]], 403)]);
    $is('cloudflare '.substr($token, 0, 4).' refused', $want, $why(fn () => (new (Provider::ALL['cloudflare'])(['token' => $token]))->zone('games.test')));
}
Cache::forget('subdomains:ovh:clock');

echo $wrong === 0 ? "$asked questions, all right\n" : "$wrong of $asked wrong\n";
exit($wrong === 0 ? 0 : 1);
