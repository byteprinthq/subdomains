<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** The owner's own name server, so its address may be a private one. https://doc.powerdns.com/authoritative/http-api/ */
final class PowerDns extends Sets
{
    public const string NAME = 'PowerDNS';

    public const array FIELDS = ['url' => false, 'token' => true];

    /**
     * The key may do everything on that server, so it travels encrypted. Without encryption only to this machine itself, and only when the
     * owner said yes to that.
     *
     * @param array<string, string> $keys
     */
    public static function refusal(array $keys): ?string
    {
        $parts = parse_url($keys['url'] ?? '') ?: [];
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if ($host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return 'api_address';
        }

        return match (strtolower($parts['scheme'] ?? '')) {
            'https' => null,
            'http' => self::isHere($host) ? (($keys['plain'] ?? '') === '1' ? null : 'plain_ask') : 'plain_never',
            default => 'api_address',
        };
    }

    private static function isHere(string $host): bool
    {
        // host.docker.internal: the machine around the container of the panel.
        return in_array($host, ['localhost', '::1', 'host.docker.internal'], true) || (str_starts_with($host, '127.') && filter_var($host, FILTER_VALIDATE_IP) !== false);
    }

    protected function find(string $name): ?Zone
    {
        $zone = $this->maybe(fn () => $this->ask('GET', "/$name.", ['rrsets' => 'false']));

        return $zone === null ? null : new Zone((string) ($zone['id'] ?? "$name."), $name, 1, in_array(strtolower($zone['kind'] ?? ''), ['slave', 'secondary', 'consumer'], true) ? 'locked' : null);
    }

    protected function sets(Zone $zone, ?string $host): array
    {
        $sets = [];
        foreach ($this->ask('GET', "/$zone->id", $host === null ? [] : ['rrset_name' => "$host."])['rrsets'] ?? [] as $one) {
            $values = array_column(array_filter($one['records'], fn (array $line): bool => ! ($line['disabled'] ?? false)), 'content');
            $sets[] = ['type' => $one['type'], 'host' => $one['name'], 'ttl' => (int) $one['ttl'], 'values' => $values];
        }

        return $sets;
    }

    protected function make(Zone $zone, Rec $rec, array $values): void
    {
        $this->patch($zone, $rec, ['changetype' => 'REPLACE', 'ttl' => $rec->ttl, 'records' => array_map(fn (string $value): array => ['content' => $value, 'disabled' => false], $values)]);
    }

    protected function put(Zone $zone, Rec $rec, array $values): void
    {
        $this->make($zone, $rec->ttl > 0 ? $rec : new Rec($rec->type, $rec->host, $rec->content, 300), $values);
    }

    protected function drop(Zone $zone, Rec $rec): void
    {
        $this->patch($zone, $rec, ['changetype' => 'DELETE']);
    }

    private function patch(Zone $zone, Rec $rec, array $set): void
    {
        $this->ask('PATCH', "/$zone->id", json: ['rrsets' => [['name' => "$rec->host.", 'type' => $rec->type] + $set]]);
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $base = rtrim($this->keys['url'], '/');
        if (self::refusal($this->keys) !== null) {
            throw new Trouble('plain');
        }
        // Machines of hosting companies answer secrets on this address.
        if (str_starts_with(gethostbyname((string) parse_url($base, PHP_URL_HOST)), '169.254.')) {
            throw new Trouble('away');
        }

        return (array) $this->send($method, "$base/api/v1/servers/localhost/zones$path", array_filter(['query' => $query, 'json' => $json]) + ['headers' => ['X-API-Key' => $this->keys['token']]])->json();
    }
}
