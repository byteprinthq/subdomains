<?php

// Everything through the real panel against the pretended provider of dns.py, on servers of its own that are deleted again.
// php panel.php <folder>; needs the installed extension and tests/up.sh.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Contracts\Servers\TogglesServerSuspension;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Subdomains\Domain;
use Subdomains\Name;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('/'));
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$last = null;
$raw = function (?User $user, string $method, string $path, array $body = [], string $queue = 'null') use ($app, $kernel, &$last): int {
    $app->forgetScopedInstances();
    $request = Request::create($path, $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $usual = config('queue.default');
    config(['queue.default' => $queue, 'queue.connections.null' => ['driver' => 'null']]);
    $last = $kernel->handle($request);
    config(['queue.default' => $usual]);
    if ($last->getStatusCode() === 500) {
        echo "500 $method $path: ", substr($last->getContent(), 0, 700), "\n";
    }

    return $last->getStatusCode();
};
// The queue does its work at once in here, and the answer is what somebody sees a moment later. $raw is the request alone, without a queue.
$send = function (?User $user, string $method, string $path, array $body = []) use ($raw, &$last): int {
    $status = $raw($user, $method, $path, $body, 'sync');
    if ($status >= 300 || $method === 'GET') {
        return $status;
    }
    $told = json_decode($last->getContent(), true);
    $now = null;
    if (str_ends_with($path, '/subdomains/test')) {
        return $raw($user, 'GET', "$path/{$told['id']}");
    }
    if (str_starts_with($path, '/api/client/') && $method === 'DELETE') {
        $now = ['later' => Name::query()->whereKey(basename($path))->exists()];
    } elseif (str_starts_with($path, '/api/client/')) {
        $raw($user, 'GET', $method === 'POST' ? $path : dirname($path));
        $now = collect(json_decode($last->getContent(), true)['names'])->firstWhere('id', $told['id']);
    } elseif (preg_match('#/(names|trials)/(\d+)/(again|claim)$#', $path, $part)) {
        $now = ['problem' => ($part[1] === 'names' ? Name::query() : Subdomains\Trial::query())->find($part[2])?->problem];
    }
    if (preg_match('#/domains/(\d+)/compare$#', $path, $part)) {
        $raw($user, 'GET', dirname($path, 3));
        $now = collect(json_decode($last->getContent(), true)['domains'])->firstWhere('id', (int) $part[1]);
    }
    if ($now !== null) {
        $last = new Illuminate\Http\JsonResponse($now);
    }

    return $status === 202 && ! str_ends_with($path, '/away') ? 200 : $status;
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode($last->getContent(), true), $key);
};

// One request of its own process, for two people at the same moment.
if (($argv[2] ?? '') === 'race') {
    [, , , $uuid, $user, $domain, $name, $start] = $argv;
    while (microtime(true) < (float) $start) {
        usleep(500);
    }
    echo $send(User::query()->find($user), 'POST', "/api/client/servers/$uuid/extensions/subdomains", ['domain' => (int) $domain, 'name' => $name]);
    exit(0);
}

$control = fn (array $body = []): array => Http::post('http://providers.test:8081/control', $body + ['x' => 1])->json();
$zone = function () use ($control): array {
    $all = array_map(fn (array $one): string => "{$one['type']} {$one['host']} {$one['content']}", $control()['records']);
    sort($all);

    return $all;
};
$here = fn (string $host): array => array_values(array_filter($zone(), fn (string $one): bool => (bool) preg_match('/ (\S+\.)?'.preg_quote($host, '/').' /', $one)));
$until = function (callable $check, int $seconds = 25): bool {
    for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(300_000)) {
        if ($check()) {
            return true;
        }
    }

    return false;
};
$free = function () use ($app): void {
    // The limits of requests a minute are tested once; here they would only be in the way.
    foreach (['subdomains-write', 'subdomains-free', 'subdomains-test', 'subdomains-answers'] as $name) {
        foreach (User::query()->pluck('id') as $id) {
            Cache::forget($name.sha1((string) $id));
            Cache::forget($name.sha1((string) $id).':timer');
        }
    }
};

$admin = User::query()->where('username', 'admin')->firstOrFail();
User::query()->where('username', 'like', 'subs-%')->delete();
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "subs-$name", 'email' => "subs-$name@example.test", 'name_first' => 'Subs', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$full, $plain, $viewer, $stranger] = [$person('full'), $person('plain'), $person('viewer'), $person('stranger')];
$egg = Egg::query()->where('name', 'Test game')->firstOrFail();
$spare = Allocation::query()->whereNull('server_id')->where('ip', '127.0.0.1')->orderByDesc('id')->limit(4)->get();
$make = fn (string $name, Allocation $at): Server => app(CreatesServers::class)->create(['name' => $name, 'description' => '', 'owner_id' => $admin->id, 'egg_id' => $egg->id, 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
    'memory' => 128, 'swap' => 0, 'disk' => 100, 'io' => 500, 'cpu' => 50, 'database_limit' => 0, 'allocation_limit' => 3, 'backup_limit' => 0, 'allocation_id' => $at->id]);
$settings = Extensions::settings('subdomains');
$kindBefore = $settings->fields($egg)->get('kind');
$aliases = $spare->mapWithKeys(fn (Allocation $one): array => [$one->id => $one->ip_alias]);
$base = '/api/admin/extensions/subdomains';
$one = $two = null;
if (Domain::query()->exists()) {
    exit("There are domains on this panel. The test needs one without.\n");
}

try {
    $control(['reset' => true]);
    $start = $zone();
    // Our own servers get real looking addresses. Nothing outside is ever asked for them.
    $spare[0]->update(['ip_alias' => '8.8.4.4']);
    $spare[1]->update(['ip_alias' => 'node7.hoster.test']);
    $spare[2]->update(['ip_alias' => null]);
    $spare[3]->update(['ip_alias' => '8.8.4.9']);
    [$one, $two] = [$make('Subs one', $spare[0]), $make('Subs two', $spare[3])];
    $is('installed', true, $until(fn (): bool => $one->fresh()->status === null && $two->fresh()->status === null, 90));
    Allocation::query()->whereKey([$spare[1]->id, $spare[2]->id])->update(['server_id' => $one->id]);
    foreach ([[$full, ['allocation.read', 'ext.subdomains.view', 'ext.subdomains.create', 'ext.subdomains.update', 'ext.subdomains.delete']], [$plain, ['file.read']], [$viewer, ['ext.subdomains.view']]] as [$user, $rights]) {
        Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $one->id, 'permissions' => ['websocket.connect', ...$rights]]);
    }
    $s = "/api/client/servers/$one->uuid/extensions/subdomains";
    $s2 = "/api/client/servers/$two->uuid/extensions/subdomains";
    $kind = function (?string $kind) use ($settings, $egg): void {
        $settings->fields($egg)->setMany(['kind' => $kind]);
    };
    $kind('minecraft');

    // Only administrators set domains up.
    foreach ([['GET', ''], ['POST', '/test'], ['POST', '/domains'], ['PATCH', '/domains/1'], ['DELETE', '/domains/1'], ['POST', '/domains/1/compare'], ['GET', '/names'], ['POST', '/names/1/again'], ['DELETE', '/names/1']] as [$method, $path]) {
        $is("nobody $method $path", 401, $send(null, $method, $base.$path));
        $is("person $method $path", 403, $send($full, $method, $base.$path));
    }

    // Before there is a domain.
    $is('empty', 200, $send($full, 'GET', $s));
    $is('no domains', [[], []], [$json('names'), $json('domains')]);

    // Setting one up. A test that passed counts for 15 minutes; one of an earlier run must not count here.
    foreach (['good-key-1234', 'read-key-1234'] as $token) {
        Cache::forget((new ReflectionMethod(Subdomains\AdminController::class, 'passed'))->invoke(app(Subdomains\AdminController::class), 'cloudflare', 'games.test', ['token' => $token]));
    }
    $access = fn (string $token = 'good-key-1234', string $name = 'games.test'): array => ['provider' => 'cloudflare', 'name' => $name, 'keys' => ['token' => $token]];
    $steps = function () use ($json): array {
        return array_map(fn (array $step): string => $step['id'].($step['ok'] ? '' : ': '.$step['problem']), $json('steps') ?? []);
    };
    $is('not tested', 422, $send($admin, 'POST', "$base/domains", $access()));
    $is('not tested why', 'untested', $json('reason'));
    foreach ([['wrong-key', ['find: key']], ['else-key-1234', ['find: zone']], ['read-key-1234', ['find', 'read', 'write: rights']], ['good-key-1234', ['find', 'read', 'write', 'remove']]] as [$token, $want]) {
        $is("test $token", 200, $send($admin, 'POST', "$base/test", $access($token)));
        $is("test $token steps", $want, $steps());
    }
    $is('test leaves nothing', $start, $zone());
    foreach ([['name' => ''], ['name' => 'nodot'], ['name' => 'a b.test'], ['name' => '-x.test'], ['name' => ['x']], ['provider' => 'nobody'], ['provider' => ''], ['keys' => []], ['keys' => ['token' => "a\r\nX: y"]], ['keys' => ['token' => ['x']]], ['keys' => 'x']] as $n => $more) {
        $is("bad test $n", 422, $send($admin, 'POST', "$base/test", $more + $access()));
    }
    $is('unreachable domain', 200, $send($admin, 'POST', "$base/test", $access(name: 'not-mine.test')));
    $is('unreachable domain why', ['find: zone'], $steps());
    $is('add', 201, $send($admin, 'POST', "$base/domains", $access()));
    $domain = $json('id');
    $is('no key in the answer', false, str_contains($last->getContent(), 'good-key'));
    $is('key encrypted', false, str_contains((string) DB::table('subdomains_domains')->value('keys'), 'good-key'));
    $send($admin, 'POST', "$base/test", $access());
    $is('add twice', 'domain_exists', $send($admin, 'POST', "$base/domains", $access()) === 422 ? $json('reason') : $last->getStatusCode());

    // The rules.
    $rules = $json() && $send($admin, 'GET', $base) === 200 ? $json('domains.0.rules') : [];
    $is('no key in the list', false, str_contains($last->getContent(), 'good-key'));
    foreach ([['limit' => -1], ['limit' => 'x'], ['min' => 0], ['min' => 40, 'max' => 10], ['max' => 64], ['ttl' => 5], ['pattern' => '(['], ['blocked' => 'x'], ['eggs' => [999999]], ['nodes' => ['x']], ['targets' => ['1' => '10.0.0.1']], ['targets' => ['1' => 'not a host']], ['open' => 'maybe']] as $n => $more) {
        $is("bad rules $n", 422, $send($admin, 'PATCH', "$base/domains/$domain", ['rules' => $more + $rules]));
    }
    $send($admin, 'PATCH', "$base/domains/$domain", ['rules' => ['min' => 40, 'max' => 10] + $rules]);
    $is('names the field for people', true, str_contains($last->getContent(), 'Most characters') && ! str_contains($json('errors.0.detail') ?? '', 'rules.'));
    $setRules = function (array $more) use (&$rules, $send, $admin, $base, $domain, $is): void {
        $rules = $more + $rules;
        $is('rules '.implode(' ', array_keys($more)), 200, $send($admin, 'PATCH', "$base/domains/$domain", ['rules' => $rules]));
    };
    $setRules(['limit' => 2, 'blocked' => ['*rude*']]);

    // Who may do what on a server.
    $all = [['GET', '', [], 'view'], ['GET', '/free', ['domain' => $domain, 'name' => 'survival'], 'create'], ['POST', '', ['domain' => $domain, 'name' => 'survival'], 'create'], ['PATCH', '/1', ['allocation' => null], 'update'], ['DELETE', '/1', [], 'delete'], ['GET', '/1/answers', [], 'view']];
    foreach ($all as [$method, $path, $body, $right]) {
        $is("nobody $method $path", 401, $send(null, $method, $s.$path, $body));
        $is("stranger $method $path", 404, $send($stranger, $method, $s.$path, $body));
        $is("plain $method $path", 403, $send($plain, $method, $s.$path, $body));
        if ($right !== 'view') {
            $is("viewer $method $path", 403, $send($viewer, $method, $s.$path, $body));
        }
    }
    $is('viewer sees', 200, $send($viewer, 'GET', $s));
    $is('viewer sees no addresses to choose', [], $json('allocations'));
    $is('viewer can nothing', ['create' => false, 'update' => false, 'delete' => false], $json('can'));

    // Free or not.
    $ask = function (string $name) use ($send, $full, $s, $domain, $json): string {
        $code = $send($full, 'GET', "$s/free", ['domain' => $domain, 'name' => $name]);

        return $code === 200 ? var_export($json('free'), true) : (string) $json('reason');
    };
    foreach (['survival' => 'true', '' => 'empty', 'ab' => 'short', 'admin' => 'blocked', 'my-rude-one' => 'blocked', 'oldies' => 'taken', 'verify2' => 'blocked', 'a.b' => 'dot'] as $name => $want) {
        $is("free $name", $want, $ask((string) $name));
    }
    $is('free on no domain', 404, $send($full, 'GET', "$s/free", ['domain' => 99999, 'name' => 'abc']));

    // A name on the main address.
    $control(['forget' => true]);
    $is('make', 201, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'Survival']));
    $first = $json('id');
    printf("one name: %d requests to the provider\n", count($control()['log']));
    $is('make state', ['ready', 'survival.games.test'], [$json('state'), $json('host')]);
    $port = $spare[0]->port;
    $is('make records', ['A survival.games.test 8.8.4.4', "SRV _minecraft._tcp.survival.games.test 0 5 $port survival.games.test"], $here('survival.games.test'));
    $is('make again', 409, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'survival']));
    $is('make on another server', 409, $send($admin, 'POST', $s2, ['domain' => $domain, 'name' => 'survival']));
    Cache::forget("subdomains:free:$domain:minecraft:oldies");
    $is('make over others', [201, 'problem', 'taken'], [$send($full, 'POST', $s, ['domain' => $domain, 'name' => 'oldies']), $json('state'), $json('problem')]);
    Name::query()->where('label', 'oldies')->delete();
    Cache::put("subdomains:free:$domain:minecraft:oldies", false, 30);
    $is('make over others, known', 409, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'oldies']));
    $is('make bad name', 422, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'www']));
    $is('make with strange address', 422, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'other', 'allocation' => $spare[3]->id]));
    $is('make without name', 422, $send($full, 'POST', $s, ['domain' => $domain]));
    $is('make list as name', 422, $send($full, 'POST', $s, ['domain' => $domain, 'name' => ['x']]));
    $is('others as they were', $start, array_values(array_diff($zone(), $here('survival.games.test'))));

    // Does it answer? Asked of the name server itself.
    Cache::put('subdomains:ns:games.test', [gethostbyname('providers.test')], 3600);
    $is('answers', 'yes', $send($full, 'GET', "$s/$first/answers") === 200 ? $json('answers') : null);
    $look = function () use ($send, $full, $s, $first, $json): ?string {
        Cache::forget("subdomains:answers:$first:".Name::query()->find($first)->done);

        return $send($full, 'GET', "$s/$first/answers") === 200 ? $json('answers') : null;
    };
    $rec = collect($control()['records'])->first(fn (array $rec): bool => $rec['type'] === 'A' && $rec['host'] === 'survival.games.test');
    $control(['change' => [$rec['id'] => '8.8.4.250']]);
    $is('answers with something else', 'not_yet', $look());
    DB::table('subdomains_records')->where('name_id', $first)->update(['updated_at' => now()->subHour()]);
    $is('for an hour', 'late', $look());
    $control(['change' => [$rec['id'] => '8.8.4.4']]);
    $is('answers again', 'yes', $look());
    $is('answers of another server', 404, $send($admin, 'GET', "$s2/$first/answers"));

    // A second one that leads to a host name, then the limit.
    $is('make on alias', 201, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'creative', 'allocation' => $spare[1]->id]));
    $second = $json('id');
    $is('alias records', ['CNAME creative.games.test node7.hoster.test', "SRV _minecraft._tcp.creative.games.test 0 5 {$spare[1]->port} node7.hoster.test"], $here('creative.games.test'));
    $is('limit', 'limit', $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'third']) === 422 ? $json('reason') : null);

    // Moving.
    $is('no address outside', 'no_address', $send($full, 'PATCH', "$s/$second", ['allocation' => $spare[2]->id]) === 422 ? $json('reason') : null);
    $is('move to strange address', 422, $send($full, 'PATCH', "$s/$second", ['allocation' => $spare[3]->id]));
    $is('move without saying where', 422, $send($full, 'PATCH', "$s/$second", []));
    $is('move', 200, $send($full, 'PATCH', "$s/$second", ['allocation' => null]));
    $is('move records', ['A creative.games.test 8.8.4.4', "SRV _minecraft._tcp.creative.games.test 0 5 $port creative.games.test"], $here('creative.games.test'));
    $is('move another server\'s', 404, $send($admin, 'PATCH', "$s2/$second", ['allocation' => null]));
    $send($full, 'PATCH', "$s/$second", ['allocation' => $spare[1]->id]);
    $setRules(['targets' => [(string) $one->node_id => 'node1.hoster.test']]);
    $is('private address, so the node', 200, $send($full, 'PATCH', "$s/$first", ['allocation' => $spare[2]->id]));
    $is('node records', ['CNAME survival.games.test node1.hoster.test', "SRV _minecraft._tcp.survival.games.test 0 5 {$spare[2]->port} node1.hoster.test"], $here('survival.games.test'));

    // The panel takes that allocation away: the name goes on with the main address.
    Allocation::query()->whereKey($spare[2]->id)->update(['server_id' => null]);
    Artisan::call('subdomains:repair');
    $is('allocation gone', true, $until(fn (): bool => $here('survival.games.test') === ['A survival.games.test 8.8.4.4', "SRV _minecraft._tcp.survival.games.test 0 5 $port survival.games.test"]));
    $is('allocation gone, logged', true, ActivityLog::query()->where('event', 'server:subdomains.moved')->where('timestamp', '>', now()->subMinute())->exists());

    // The main address changes, then a game that cannot find a port.
    $one->fresh()->update(['allocation_id' => $spare[1]->id]);
    $is('main address changed', true, $until(fn (): bool => ($here('survival.games.test')[0] ?? '') === 'CNAME survival.games.test node7.hoster.test'));
    $one->fresh()->update(['allocation_id' => $spare[0]->id]);
    $until(fn (): bool => ($here('survival.games.test')[0] ?? '') === 'A survival.games.test 8.8.4.4');
    $kind('rust');
    // The queue may still be at this name, then the repair leaves it to the next round, as the schedule does.
    $is('no service for Rust', true, $until(fn (): bool => Artisan::call('subdomains:repair') === 0 && $here('survival.games.test') === ['A survival.games.test 8.8.4.4']));
    $send($full, 'GET', $s);
    $is('port stays needed', "survival.games.test:$port", collect($json('names'))->firstWhere('id', $first)['join'] ?? null);
    $kind('minecraft');
    Artisan::call('subdomains:repair');
    $is('service back', true, $until(fn (): bool => count($here('survival.games.test')) === 2));

    // Suspended and back.
    $suspend = app(TogglesServerSuspension::class);
    $turn = fn (string $to) => $suspend->toggle($one->fresh(), $to);
    $turn('suspend');
    $is('suspended', true, $until(fn (): bool => $here('survival.games.test') === [] && $here('creative.games.test') === []));
    $is('suspended, still ours', 409, $send($admin, 'POST', $s2, ['domain' => $domain, 'name' => 'survival']));
    $turn('unsuspend');
    $is('back again', true, $until(fn (): bool => count($here('survival.games.test')) === 2 && count($here('creative.games.test')) === 2));

    // Somebody changes things at the provider.
    $free();
    $find = fn (string $type, string $host): array => collect($control()['records'])->first(fn (array $rec): bool => $rec['type'] === $type && $rec['host'] === $host);
    $control(['change' => [$find('A', 'survival.games.test')['id'] => '198.51.100.66'], 'remove' => [$find('SRV', '_minecraft._tcp.creative.games.test')['id']], 'add' => [['TXT', 'stranger.games.test', '"mine"', 300, '']]]);
    $is('compare', 200, $send($admin, 'POST', "$base/domains/$domain/compare"));
    $is('compare repairs', [2, 2, 'A survival.games.test 8.8.4.4'], [count($here('survival.games.test')), count($here('creative.games.test')), $here('survival.games.test')[0]]);
    $is('compare leaves others', ['TXT stranger.games.test "mine"'], $here('stranger.games.test'));
    $before = $zone();
    $control(['forget' => true]);
    $send($admin, 'POST', "$base/domains/$domain/compare");
    $log = $control()['log'];
    $is('nothing to do, nothing written', [$before, []], [$zone(), array_values(array_filter($log, fn (array $one): bool => $one[1] !== 'GET'))]);
    // Ours is replaced by a record of somebody else with another number.
    $control(['remove' => [$find('A', 'survival.games.test')['id']], 'add' => [['A', 'survival.games.test', '198.51.100.70', 300, '']]]);
    $send($admin, 'POST', "$base/domains/$domain/compare");
    $is('theirs stays', true, in_array('A survival.games.test 198.51.100.70', $here('survival.games.test'), true) && ! in_array('A survival.games.test 8.8.4.4', $here('survival.games.test'), true));
    $send($full, 'GET', $s);
    $is('and it is said', ['problem', 'taken'], array_values(array_intersect_key(collect($json('names'))->firstWhere('id', $first), ['state' => 1, 'problem' => 1])));
    $is('troubled list', 1, $send($admin, 'GET', "$base/names", ['troubled' => 1]) === 200 ? $json('total') : null);
    $control(['remove' => [$find('A', 'survival.games.test')['id']]]);
    $is('again', 200, $send($admin, 'POST', "$base/names/$first/again"));
    $is('again works', 2, count($here('survival.games.test')));

    // The provider has a bad day.
    $free();
    $is('remove', 200, $send($full, 'DELETE', "$s/$second"));
    $is('remove records', [false, []], [$json('later'), $here('creative.games.test')]);
    $control(['mode' => ['down' => 1]]);
    $is('free is unknown', 'NULL', $ask('nether'));
    $is('make while away', [201, 'waiting', null], [$send($full, 'POST', $s, ['domain' => $domain, 'name' => 'nether']), $json('state'), $json('problem')]);
    Name::query()->where('label', 'nether')->delete();
    $is('test while away', ['find: away'], $send($admin, 'POST', "$base/test", $access()) === 200 ? $steps() : null);
    $is('move while away', ['waiting', null], $send($full, 'PATCH', "$s/$first", ['allocation' => $spare[1]->id]) === 200 ? [$json('state'), $json('problem')] : null);
    $catchUp = function () use ($domain): void {
        Name::query()->whereNotNull('due_at')->update(['due_at' => now()->subSecond()]);
        Cache::forget("subdomains:rest:$domain");
        Artisan::call('subdomains:repair');
    };
    $control(['mode' => ['down' => 0]]);
    $catchUp();
    $is('caught up', true, $until(fn (): bool => ($here('survival.games.test')[0] ?? '') === 'CNAME survival.games.test node7.hoster.test'));
    $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'nether']);
    $third = $json('id');
    $control(['mode' => ['down' => 1]]);
    $is('remove while away', true, $send($full, 'DELETE', "$s/$third") === 200 ? $json('later') : null);
    $is('slot is free at once', 1, $send($full, 'GET', $s) === 200 ? $json('domains.0.left') : null);
    $control(['mode' => ['down' => 0, 'busy' => 1]]);
    $is('move while busy', 'waiting', $send($full, 'PATCH', "$s/$first", ['allocation' => null]) === 200 ? $json('state') : null);
    $is('waits as long as asked', true, Name::query()->find($first)->due_at->gt(now()->addSeconds(90)));
    $control(['mode' => ['busy' => 0]]);
    $catchUp();
    $is('both settled', true, $until(fn (): bool => $here('nether.games.test') === [] && ($here('survival.games.test')[0] ?? '') === 'A survival.games.test 8.8.4.4'));
    $is('forgotten', false, Name::query()->whereKey($third)->exists());

    // The provider makes the record, but its answer never arrives: found again instead of made twice.
    $control(['mode' => ['lose' => 1]]);
    $is('answer lost', 201, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'lostone']));
    $lost = $json('id');
    $control(['mode' => ['lose' => 0]]);
    $catchUp();
    $is('found again', true, $until(fn (): bool => count($here('lostone.games.test')) === 2 && Name::query()->find($lost)?->state === 'ready'));
    $is('remove it', [], $send($full, 'DELETE', "$s/$lost") === 200 ? $here('lostone.games.test') : null);
    $control(['mode' => ['full' => 1]]);
    $is('no more records', ['problem', 'owner'], $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'toomany']) === 201 ? [$json('state'), $json('problem')] : null);
    $many = $json('id');
    $is('no more records, for the owner', ['full', 'Record quota exceeded.'], $send($admin, 'GET', "$base/names", ['search' => 'toomany']) === 200 ? [$json('names.0.problem'), $json('names.0.said')] : null);
    $send($full, 'DELETE', "$s/$many");
    $control(['mode' => ['full' => 0]]);

    // Many people, one name, the same moment. Then one person, many names, one place left.
    $free();
    $race = function (array $calls) use ($argv): array {
        $at = (string) (microtime(true) + 3);
        $runs = $codes = [];
        foreach ($calls as $n => $call) {
            $runs[$n] = [proc_open(['php', __FILE__, $argv[1] ?? '-', 'race', ...array_map(strval(...), $call), $at], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes), $pipes[1]];
        }
        foreach ($runs as [$run, $out]) {
            $codes[] = trim(stream_get_contents($out));
            proc_close($run);
        }
        sort($codes);

        return array_count_values($codes);
    };
    $is('race for one name', [201 => 1, 409 => 5], $race([...array_fill(0, 3, [$one->uuid, $full->id, $domain, 'winner']), ...array_fill(0, 3, [$two->uuid, $admin->id, $domain, 'winner'])]));
    $is('race, one set of records', 2, count($here('winner.games.test')));
    Name::query()->where('label', 'winner')->get()->each(fn (Name $name) => $send($admin, 'DELETE', "$base/names/$name->id"));
    $is('race for the last place', [201 => 1, 422 => 4], $race(array_map(fn (int $n): array => [$one->uuid, $full->id, $domain, "place$n"], range(1, 5))));

    // Letters of other writings, eggs, nodes, closed.
    $free();
    $setRules(['limit' => 0]);
    $is('Arabic refused', 'letters', $ask('سيرفر'));
    $setRules(['international' => true]);
    $is('Arabic', 201, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'سيرفر']));
    $is('Arabic shown', ['سيرفر.games.test', true], [$json('shown'), str_starts_with($json('host'), 'xn--')]);
    $is('Arabic found', 1, $send($admin, 'GET', "$base/names", ['search' => 'سيرفر']) === 200 ? $json('total') : null);
    $is('imitation', 'mixed', $ask('pаypal'));
    foreach (['open' => false, 'eggs' => [Egg::query()->whereKeyNot($egg->id)->value('id')]] as $rule => $value) {
        $was = $rules[$rule];
        $setRules([$rule => $value]);
        $is("$rule: none offered", [], $send($full, 'GET', $s) === 200 ? $json('domains') : null);
        $is("$rule: none made", 404, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'another']));
        $is("$rule: the old ones stay", 2, count($here('survival.games.test')));
        $setRules([$rule => $was]);
    }

    // The overview.
    foreach (['surv' => 1, 'survival.games.test' => 1, 'survival.other' => 0, 'Subs one' => 3, 'subs-full' => 3, '%' => 0, '_' => 0, "'" => 0] as $search => $many) {
        $is("search $search", $many, $send($admin, 'GET', "$base/names", ['search' => $search]) === 200 ? $json('total') : null);
    }
    $is('bad page', 422, $send($admin, 'GET', "$base/names", ['page' => -1]));
    $is('page too far', 200, $send($admin, 'GET', "$base/names", ['page' => 500]));
    $place = Name::query()->where('label', 'like', 'place%')->first();
    $is('forget only here', 200, $send($admin, 'DELETE', "$base/names/$place->id?leave=1"));
    $is('its records stay', 2, count($here($place->host())));
    $is('gone name', 404, $send($admin, 'DELETE', "$base/names/$place->id"));
    $is('name over records left behind', [201, 'taken'], [$send($full, 'POST', $s, ['domain' => $domain, 'name' => $place->label]), $json('problem')]);
    Name::query()->where('label', $place->label)->delete();

    // Another key, another provider.
    $is('key empty keeps it', 200, $send($admin, 'POST', "$base/test", ['domain' => $domain] + $access('')));
    $is('key empty works', ['find', 'read', 'write', 'remove'], $steps());
    $is('save with the kept key', 200, $send($admin, 'PATCH', "$base/domains/$domain", $access('')));
    $send($admin, 'POST', "$base/test", ['domain' => $domain, 'provider' => 'digitalocean'] + $access());
    $is('other provider with names', 'domain_in_use', $send($admin, 'PATCH', "$base/domains/$domain", ['provider' => 'digitalocean'] + $access()) === 422 ? $json('reason') : null);
    // The key is taken back at the provider.
    Domain::query()->find($domain)->update(['keys' => ['token' => 'wrong-key']]);
    $is('dead key', 200, $send($admin, 'POST', "$base/domains/$domain/compare"));
    $is('dead key said', 'key', $json('problem'));
    $is('dead key, only what helps', [201, 'owner', false], [$send($full, 'POST', $s, ['domain' => $domain, 'name' => 'deadkey']), $json('problem'), str_contains($last->getContent(), 'Token')]);
    Name::query()->where('label', 'deadkey')->delete();
    $control(['remove' => [$find('A', 'survival.games.test')['id']]]);
    $send($admin, 'POST', "$base/test", ['domain' => $domain] + $access());
    $is('new key', 200, $send($admin, 'PATCH', "$base/domains/$domain", $access()));
    $send($admin, 'POST', "$base/domains/$domain/compare");
    $is('works again', [null, 2], [$json('problem'), count($here('survival.games.test'))]);

    // The server goes, its names too.
    $is('second server', 201, $send($admin, 'POST', $s2, ['domain' => $domain, 'name' => 'farewell']));
    $is('second server records', 2, count($here('farewell.games.test')));
    app(DeletesServers::class)->delete($two->fresh());
    $is('server deleted', true, $until(function () use ($here): bool {
        Artisan::call('subdomains:repair');

        return $here('farewell.games.test') === [];
    }, 60));
    $two = null;

    // A name whose server is gone, removed by the owner.
    $free();
    $setRules(['limit' => 0]);
    $is('orphan', 201, $send($full, 'POST', $s, ['domain' => $domain, 'name' => 'orphan']));
    $orphan = $json('id');
    DB::table('subdomains_names')->where('id', $orphan)->update(['server_id' => null]);
    $is('orphan removed', [200, []], [$send($admin, 'DELETE', "$base/names/$orphan"), $here('orphan.games.test')]);
    $is('orphan logged', true, ActivityLog::query()->where('event', 'admin:subdomains.name-delete')->where('timestamp', '>', now()->subMinute())->exists());

    // Two administrators at the same moment: the other one is written between our look and our writing.
    $is('test the second domain', 200, $send($admin, 'POST', "$base/test", $access(name: 'example-two.test')));
    $faster = true;
    Domain::creating(function (Domain $one) use (&$faster): void {
        if ($faster) {
            $faster = false;
            DB::table('subdomains_domains')->insert(['name' => $one->name, 'provider' => 'cloudflare', 'keys' => 'x', 'zone' => '{}', 'rules' => '{}']);
        }
    });
    $is('two at once', [422, 'domain_exists'], [$send($admin, 'POST', "$base/domains", $access(name: 'example-two.test')), $json('reason')]);
    DB::table('subdomains_domains')->where('name', 'example-two.test')->delete();

    // A test whose record cannot be taken away again.
    $free();
    $trials = fn (): array => $send($admin, 'GET', $base) === 200 ? $json('trials') : [];
    $control(['mode' => ['nodelete' => 1]]);
    $send($admin, 'POST', "$base/test", $access(name: 'example-two.test'));
    $is('may not remove', ['find', 'read', 'write', 'remove: rights'], $steps());
    $left = $json('left');
    $is('says what is left', 1, count($here((string) $left)));
    $is('listed', [$left, 'rights'], [$trials()[0]['host'] ?? null, $trials()[0]['problem'] ?? null]);
    $is('no key in the list of tests', false, str_contains($last->getContent(), 'good-key'));
    $is('its key is encrypted', false, str_contains((string) DB::table('subdomains_trials')->value('keys'), 'good-key'));
    $is('try again, still not', 'rights', $send($admin, 'POST', "$base/trials/{$trials()[0]['id']}/again") === 200 ? $json('problem') : null);
    Artisan::call('subdomains:repair');
    $is('waits', 1, count($here((string) $left)));
    $control(['mode' => ['nodelete' => 0]]);
    DB::table('subdomains_trials')->update(['due_at' => now()->subSecond()]);
    Artisan::call('subdomains:repair');
    $is('removed by the schedule', [[], []], [$here((string) $left), $trials()]);
    $control(['mode' => ['lose' => 1]]);
    $send($admin, 'POST', "$base/test", $access(name: 'example-two.test'));
    $control(['mode' => ['lose' => 0]]);
    $is('answer of the test lost', ['find', 'read', 'write: away'], $steps());
    $left = $json('left');
    $is('it was made', 1, count($here((string) $left)));
    $is('again', [200, null, []], [$send($admin, 'POST', "$base/trials/{$trials()[0]['id']}/again"), $json('problem'), $here((string) $left)]);
    $control(['mode' => ['nodelete' => 1]]);
    $send($admin, 'POST', "$base/test", $access(name: 'example-two.test'));
    $control(['mode' => ['nodelete' => 0], 'remove' => [collect($control()['records'])->firstWhere('host', $json('left'))['id']]]);
    $is('I removed it', [200, []], [$send($admin, 'DELETE', "$base/trials/{$trials()[0]['id']}"), $trials()]);
    foreach ([['POST', '/trials/1/again'], ['DELETE', '/trials/1'], ['POST', '/names/1/claim']] as [$method, $path]) {
        $is("nobody $method $path", 401, $send(null, $method, $base.$path));
        $is("person $method $path", 403, $send($full, $method, $base.$path));
        $is("missing $method $path", 404, $send($admin, $method, $base.preg_replace('/1/', '999999', $path), ['ours' => true]));
    }
    $is('PowerDNS without encryption', [422, 'plain_never'], [$send($admin, 'POST', "$base/test", ['provider' => 'powerdns', 'name' => 'games.test', 'keys' => ['url' => 'http://10.0.0.5:8081', 'token' => 'x']]), $json('reason')]);
    $is('PowerDNS here, not allowed', [422, 'plain_ask'], [$send($admin, 'POST', "$base/test", ['provider' => 'powerdns', 'name' => 'games.test', 'keys' => ['url' => 'http://127.0.0.1:8081', 'token' => 'x']]), $json('reason')]);
    $is('PowerDNS here, allowed', 'away', $send($admin, 'POST', "$base/test", ['provider' => 'powerdns', 'name' => 'games.test', 'keys' => ['url' => 'http://127.0.0.1:9', 'token' => 'x', 'plain' => '1']]) === 200 ? $json('steps.0.problem') : null);

    // The domain goes.
    $is('delete domain', true, $send($admin, 'DELETE', "$base/domains/$domain") === 200 ? $json('later') : null);
    $is('domain gone', true, $until(function () use ($domain): bool {
        Artisan::call('subdomains:repair');

        return ! Domain::query()->whereKey($domain)->exists();
    }, 60));
    $left = [...array_filter($zone(), fn (string $one): bool => str_contains($one, $place->host())), 'TXT stranger.games.test "mine"'];
    $want = [...$start, ...$left];
    sort($want);
    $is('only others are left', $want, $zone());
    $domain = null;

    // Answers that get lost, at every provider, also while somebody else makes the very same record. What is not surely ours is never touched.
    $kind('rust');
    $keeper = app(Subdomains\Keeper::class);
    foreach (Subdomains\Providers\Provider::ALL as $id => $class) {
        $keys = match ($id) {
            'powerdns' => ['url' => 'https://providers.test', 'token' => 'good-key-1234', 'plain' => ''],
            'porkbun' => ['key' => 'pk1_test', 'token' => 'good-key-1234'],
            'ovh' => ['key' => 'app-key', 'token' => 'app-secret', 'consumer' => 'good-key-1234'],
            default => ['token' => 'good-key-1234'],
        };
        $control(['reset' => true]);
        $dns = new $class($keys);
        $area = $dns->zone('games.test');
        $at = Domain::query()->create(['name' => 'games.test', 'provider' => $id, 'keys' => $keys, 'zone' => (array) $area, 'rules' => ['ttl' => 900] + Domain::RULES, 'checked_at' => now()]);
        $send($admin, 'GET', $base);
        $is("$id no secret on the page", [], array_values(array_filter($keys, fn (string $value, string $field): bool => ! in_array($field, ['url', 'plain'], true) && str_contains($last->getContent(), $value), ARRAY_FILTER_USE_BOTH)));
        $new = fn (string $label): Name => Name::query()->create(['domain_id' => $at->id, 'label' => $label, 'server_id' => $one->id, 'server_name' => 'Subs one', 'state' => 'new']);
        $go = function (Name $name, array $mode = [], ?bool $claim = null) use ($keeper, $control): ?string {
            $control(['mode' => $mode]);
            $keeper->trySettle($name, null, $claim);
            $control(['mode' => array_fill_keys(array_keys($mode), 0)]);
            $name = $name->fresh();

            return $name === null ? null : $name->state.($name->problem ? ": $name->problem" : '');
        };
        $a = fn (string $label, string $ip = '8.8.4.4'): string => "A $label.games.test $ip";
        $asks = ! $dns->marks();
        $byWords = in_array($id, ['desec', 'powerdns'], true);

        // Made, but the answer is lost.
        $name = $new('one');
        $is("$id lost", 'waiting: away', $go($name, ['loseall' => 1]));
        $is("$id lost, but made", [$a('one')], $here('one.games.test'));
        $is("$id lost, then", $asks ? 'problem: unsure' : 'ready', $go($name));
        if ($asks) {
            $is("$id asks about", $a('one'), $name->fresh()->said);
            $is("$id asks in the list", 1, $send($admin, 'GET', "$base/names", ['troubled' => 1]) === 200 ? $json('total') : null);
            $is("$id bad answer", 422, $send($admin, 'POST', "$base/names/$name->id/claim", ['ours' => 'perhaps']));
            $is("$id ours", [200, null], [$send($admin, 'POST', "$base/names/$name->id/claim", ['ours' => true]), $json('problem')]);
            $is("$id asked once", 404, $send($admin, 'POST', "$base/names/$name->id/claim", ['ours' => false]));
        }
        $is("$id one record", [$a('one')], $here('one.games.test'));

        // A change whose answer is lost.
        $spare[0]->fresh()->update(['ip_alias' => '8.8.4.5']);
        $is("$id change lost", 'waiting: away', $go($name, ['loseall' => 1]));
        $is("$id change lost, then", $byWords ? 'problem: unsure' : 'ready', $go($name));
        $byWords && $is("$id change was ours", 'ready', $go($name, [], true));
        $is("$id changed", [$a('one', '8.8.4.5')], $here('one.games.test'));
        // A change that never arrived.
        $spare[0]->fresh()->update(['ip_alias' => '8.8.4.4']);
        $is("$id change dropped", 'waiting: away', $go($name, ['drop' => 1]));
        $is("$id change dropped, then", ['ready', [$a('one')]], [$go($name), $here('one.games.test')]);
        $name->update(['state' => 'going']);
        $is("$id removed", [null, []], [$go($name), $here('one.games.test')]);

        // Never made, and a stranger makes the very same record in between.
        foreach (['stays', 'goes'] as $n => $what) {
            $name = $new("two$n");
            $is("$id dropped", ['waiting: away', []], [$go($name, ['drop' => 1]), $here("two$n.games.test")]);
            $control(['add' => [['A', "two$n.games.test", '8.8.4.4', 900, '']]]);
            $theirs = collect($control()['records'])->firstWhere('host', "two$n.games.test")['id'];
            if ($what === 'goes') {
                $name->update(['state' => 'going']);
                $is("$id going, not sure", $asks ? 'going: unsure' : null, $go($name));
                $asks && $is("$id going, not ours", null, $go($name, [], false));
            } else {
                $is("$id stranger's", $asks ? 'problem: unsure' : 'problem: taken', $go($name));
                $asks && $is("$id not ours", 'problem: taken', $go($name, [], false));
                $name->update(['state' => 'going']);
                $is("$id goes without it", null, $go($name));
            }
            $is("$id stranger's stays", [$theirs], collect($control()['records'])->where('host', "two$n.games.test")->pluck('id')->all());
        }
        if ($id === 'ovh') {
            $name = $new('three');
            $is('ovh not published', 'waiting: away', $go($name, ['norefresh' => 1]));
            $is('ovh published later', ['ready', [$a('three')], false], [$go($name), $here('three.games.test'), Cache::has('subdomains:unpublished:games.test')]);
        }
        if ($id === 'hetzner') {
            // Ours was removed by hand and somebody made the same one: the note is missing on it.
            $name = $new('four');
            $go($name);
            $control(['remove' => [collect($control()['records'])->firstWhere('host', 'four.games.test')['id']], 'add' => [['A', 'four.games.test', '8.8.4.4', 900, '']]]);
            $name->update(['state' => 'going']);
            $is('hetzner the same words, another hand', [null, [$a('four')]], [$go($name), $here('four.games.test')]);
        }
        $at->delete();
    }
    $kind('minecraft');

    // No request waits for the provider, and nothing is lost when the queue does not run.
    $control(['reset' => true]);
    $at = Domain::query()->create(['name' => 'games.test', 'provider' => 'cloudflare', 'keys' => ['token' => 'good-key-1234'], 'zone' => (array) (new Subdomains\Providers\Cloudflare(['token' => 'good-key-1234']))->zone('games.test'), 'rules' => ['ttl' => 900, 'limit' => 5] + Domain::RULES, 'checked_at' => now()]);
    $calls = function () use ($control): int {
        $count = count($control()['log']);
        $control(['forget' => true]);

        return $count;
    };
    $round = function (): void {
        Name::query()->whereNotNull('due_at')->update(['due_at' => now()->subSecond()]);
        Artisan::call('subdomains:repair');
    };
    $calls();
    $is('make, at once', [201, 'making', 'quick.games.test'], [$raw($full, 'POST', $s, ['domain' => $at->id, 'name' => 'QUICK']), $json('state'), $json('host')]);
    $quick = $json('id');
    $is('make asks nobody', 0, $calls());
    $round();
    $is('make without a queue', 'ready', Name::query()->find($quick)?->state);
    $calls();
    $changes = fn (): int => ActivityLog::query()->where('event', 'server:subdomains.update')->count();
    $before = $changes();
    $is('move nowhere', [200, 'ready'], [$raw($full, 'PATCH', "$s/$quick", ['allocation' => null]), $json('state')]);
    $is('move nowhere asks nobody', [0, $before], [$calls(), $changes()]);
    $is('move, at once', [200, 'changing', "node7.hoster.test:{$spare[1]->port}"], [$raw($full, 'PATCH', "$s/$quick", ['allocation' => $spare[1]->id]), $json('state'), $json('address')]);
    $is('move asks nobody', 0, $calls());
    $round();
    $is('move without a queue', ['ready', 'CNAME quick.games.test node7.hoster.test'], [Name::query()->find($quick)?->state, $here('quick.games.test')[0] ?? null]);
    $calls();
    $is('compare, at once', [202, true], [$raw($admin, 'POST', "$base/domains/$at->id/compare"), $raw($admin, 'GET', $base) === 200 ? $json('domains.0.comparing') : null]);
    $is('again, at once', 202, $raw($admin, 'POST', "$base/names/$quick/again"));
    $is('test, at once', 202, $raw($admin, 'POST', "$base/test", $access()));
    $id = $json('id');
    $is('test goes on', [200, null], [$raw($admin, 'GET', "$base/test/$id"), $json('steps')]);
    $is('test of nobody', [404, 403], [$raw($admin, 'GET', "$base/test/".str_repeat('a', 40)), $raw($full, 'GET', "$base/test/$id")]);
    $is('nobody was asked', 0, $calls());
    $round();
    $is('compare without a queue', false, $raw($admin, 'GET', $base) === 200 ? $json('domains.0.comparing') : null);
    $calls();
    $is('remove, at once', 202, $raw($full, 'DELETE', "$s/$quick"));
    $is('remove asks nobody', [0, 'going'], [$calls(), Name::query()->find($quick)?->state]);
    $round();
    $is('remove without a queue', [null, []], [Name::query()->find($quick), $here('quick.games.test')]);
    $job = new Subdomains\RunCheck('x', 'cloudflare', 'games.test', ['token' => 'good-key-1234'], 'y');
    $is('a key waits encrypted', true, $job instanceof Illuminate\Contracts\Queue\ShouldBeEncrypted);
    $at->delete();

    // Everything goes, for an owner who removes the extension.
    $control(['reset' => true]);
    foreach (['GET', 'POST'] as $method) {
        $is("nobody $method away", $method === 'GET' ? 405 : 401, $send(null, $method, "$base/away"));
    }
    $is('person away', 403, $send($full, 'POST', "$base/away"));
    $make = function (string $provider, string $name) use ($one): Domain {
        $keys = ['token' => 'good-key-1234'];
        $area = (new (Subdomains\Providers\Provider::ALL[$provider])($keys))->zone($name);

        return Domain::query()->create(['name' => $name, 'provider' => $provider, 'keys' => $keys, 'zone' => (array) $area, 'rules' => ['ttl' => 900] + Domain::RULES, 'checked_at' => now()]);
    };
    $put = function (Domain $at, string $label) use ($one, $keeper): Name {
        $name = Name::query()->create(['domain_id' => $at->id, 'label' => $label, 'server_id' => $one->id, 'server_name' => 'Subs one', 'state' => 'new']);
        $keeper->trySettle($name);

        return $name->fresh();
    };
    $at = $make('cloudflare', 'games.test');
    $before = $zone();
    $control(['add' => [['A', 'theirs.games.test', '8.8.4.4', 900, '']]]);
    foreach (['red', 'green', 'blue'] as $label) {
        $is("$label ready", 'ready', $put($at, $label)->state);
    }
    $send($admin, 'GET', $base);
    $is('away, before', ['records' => 6, 'names' => 3, 'going' => 0, 'stuck' => []], $json('away'));

    // The provider lets nothing go: it is said, and nothing is forgotten. The queue of the panel works on them as well, so we wait for it.
    $control(['mode' => ['nodelete' => 1]]);
    $is('away started', 202, $send($admin, 'POST', "$base/away"));
    $stuck = $until(function () use ($send, $admin, $base, $json): bool {
        Artisan::call('subdomains:repair');
        $send($admin, 'GET', $base);

        return $json('away.stuck.0.problem') !== null;
    });
    $is('away, refused', [true, 'games.test', 3, 3, 3], [$stuck, $json('away.stuck.0.domain'), $json('away.names'), $json('away.going'), Name::query()->count()]);
    $is('away, in the list', true, $send($admin, 'GET', "$base/names", ['troubled' => 1]) === 200 && $json('total') >= 1);
    $is('no new names meanwhile', false, $at->fresh()->rule('open'));
    $control(['mode' => ['nodelete' => 0]]);
    $is('away again', 202, $send($admin, 'POST', "$base/away"));
    $is('away, all', true, $until(function (): bool {
        Artisan::call('subdomains:repair');

        return Name::query()->doesntExist();
    }));
    $is('away, theirs stays', true, array_values(array_diff($zone(), $before)) === ['A theirs.games.test 8.8.4.4']);
    $send($admin, 'GET', $base);
    $is('away, after', ['records' => 0, 'names' => 0, 'going' => 0, 'stuck' => []], $json('away'));
    $is('away, the domain stays', 1, count($json('domains')));

    // Its time is limited.
    $name = $put($at, 'slow');
    $name->update(['state' => 'going', 'due_at' => now()->subMinute()]);
    $is('no time left', 0, $keeper->run(until: microtime(true) - 1)['looked']);

    // A removal asked for while somebody is still at the provider is not forgotten.
    $name = $put($at, 'late');
    $old = $name->fresh();
    $name->update(['state' => 'going', 'due_at' => now()->addHour()]);
    (fn () => $this->finish($old, Subdomains\Wanted::of($old), null))->call($keeper);
    $is('removal while it is made', 'going', $name->fresh()->state);
    (fn () => $this->later($old, new Subdomains\Trouble('away')))->call($keeper);
    $is('removal while it fails', 'going', $name->fresh()->state);
    $at->delete();

    // Too many requests.
    $free();
    $codes = [];
    for ($n = 0; $n < 25; $n++) {
        $codes[] = $send($full, 'DELETE', "$s/999999");
    }
    $is('slowed down', [404, 429], [$codes[0], end($codes)]);
    $free();

    // The log names nothing secret.
    $logged = ActivityLog::query()->where('event', 'like', '%subdomains%')->where('timestamp', '>', now()->subMinutes(15))->get();
    foreach (['server:subdomains.create', 'server:subdomains.update', 'server:subdomains.delete', 'admin:subdomains.domain-create', 'admin:subdomains.domain-update', 'admin:subdomains.domain-delete', 'admin:subdomains.take-away'] as $event) {
        $is("logged $event", true, $logged->contains('event', $event));
    }
    $is('no key in the log', false, str_contains($logged->toJson(), 'good-key'));
} finally {
    $control(['reset' => true]);
    Domain::query()->get()->each->delete();
    Subdomains\Trial::query()->delete();
    foreach (array_filter([$one, $two]) as $server) {
        app(DeletesServers::class)->delete($server->fresh());
    }
    $until(fn (): bool => Server::query()->where('name', 'like', 'Subs %')->doesntExist(), 60) || print "The test servers are still there.\n";
    Allocation::query()->whereKey($spare->pluck('id'))->where('server_id', $one?->id)->update(['server_id' => null]);
    foreach ($aliases as $id => $alias) {
        Allocation::query()->whereKey($id)->update(['ip_alias' => $alias]);
    }
    $settings->fields($egg)->setMany(['kind' => $kindBefore]);
    User::query()->where('username', 'like', 'subs-%')->delete();
}

echo "$asked questions, ", $wrong ? "$wrong wrong" : 'all right', "\n";
exit($wrong ? 1 : 0);
