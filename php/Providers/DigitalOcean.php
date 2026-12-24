<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Subdomains\Rec;
use Subdomains\Zone;

/** https://docs.digitalocean.com/reference/api/reference/domain-records/ */
final class DigitalOcean extends Provider
{
    public const string NAME = 'DigitalOcean';

    private const string API = 'https://api.digitalocean.com/v2/domains/';

    protected function find(string $name): ?Zone
    {
        return $this->maybe(fn () => $this->ask('GET', $name)) === null ? null : new Zone($name, $name, 30);
    }

    public function at(Zone $zone, string $host): array
    {
        return array_values(array_filter($this->pages($zone, ['name' => $host]), fn (Rec $rec): bool => $rec->host === $host));
    }

    public function all(Zone $zone): array
    {
        return $this->pages($zone, []);
    }

    public function create(Zone $zone, Rec $rec): string
    {
        return (string) $this->ask('POST', "$zone->name/records", json: $this->body($zone, $rec))['domain_record']['id'];
    }

    public function update(Zone $zone, string $id, Rec $rec): string
    {
        return (string) $this->ask('PATCH', "$zone->name/records/$id", json: $this->body($zone, $rec))['domain_record']['id'];
    }

    public function remove(Zone $zone, string $id): void
    {
        $this->maybe(fn () => $this->ask('DELETE', "$zone->name/records/$id"));
    }

    /** @return array<string, mixed> */
    private function body(Zone $zone, Rec $rec): array
    {
        $body = ['type' => $rec->type, 'name' => $rec->within($zone->name) ?: '@', 'ttl' => $rec->ttl];
        if ($rec->type === 'SRV') {
            [$priority, $weight, $port, $target] = $rec->srv();

            return $body + ['priority' => $priority, 'weight' => $weight, 'port' => $port, 'data' => "$target.", 'flags' => null, 'tag' => null];
        }

        return $body + ['data' => $rec->value()];
    }

    /** @return list<Rec> */
    private function pages(Zone $zone, array $query): array
    {
        $all = [];
        for ($page = 1; $page <= 500; $page++) {
            $answer = $this->ask('GET', "$zone->name/records", $query + ['page' => $page, 'per_page' => 200]);
            foreach ($answer['domain_records'] ?? [] as $one) {
                $target = $one['data'] === '@' ? $zone->name : $one['data'];
                $all[] = new Rec($one['type'], ($one['name'] === '@' ? '' : $one['name'].'.').$zone->name, $one['type'] === 'SRV' ? "{$one['priority']} {$one['weight']} {$one['port']} $target" : (string) $target, (int) ($one['ttl'] ?? 0), (string) $one['id']);
            }
            if (! isset($answer['links']['pages']['next'])) {
                break;
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path, array $query = [], ?array $json = null): array
    {
        return (array) $this->send($method, self::API.$path, array_filter(['query' => $query, 'json' => $json]) + ['headers' => ['Authorization' => 'Bearer '.$this->keys['token']]])->json();
    }
}
