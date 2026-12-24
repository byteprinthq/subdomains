<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\Response;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** https://porkbun.com/api/json/v3/documentation */
final class Porkbun extends Provider
{
    public const string NAME = 'Porkbun';

    public const array FIELDS = ['key' => true, 'token' => true];

    private const string API = 'https://api.porkbun.com/api/json/v3/';

    protected function find(string $name): ?Zone
    {
        if ($this->maybe(fn () => $this->ask("dns/retrieve/$name")) === null) {
            return null;
        }

        return new Zone($name, $name, 600, $this->isElsewhere($name) ? 'elsewhere' : null);
    }

    public function at(Zone $zone, string $host): array
    {
        return array_values(array_filter($this->all($zone), fn (Rec $rec): bool => $rec->host === $host));
    }

    public function all(Zone $zone): array
    {
        return array_map(fn (array $one): Rec => new Rec($one['type'], $one['name'], ($one['type'] === 'SRV' ? (int) ($one['prio'] ?? 0).' ' : '').$one['content'], (int) $one['ttl'], (string) $one['id'], $one['notes'] ?? null), array_values($this->ask("dns/retrieve/$zone->name")['records'] ?? []));
    }

    public function create(Zone $zone, Rec $rec): string
    {
        return (string) $this->ask("dns/create/$zone->name", $this->body($zone, $rec))['id'];
    }

    public function update(Zone $zone, string $id, Rec $rec): string
    {
        $this->ask("dns/edit/$zone->name/$id", $this->body($zone, $rec));

        return $id;
    }

    public function remove(Zone $zone, string $id): void
    {
        $this->maybe(fn () => $this->ask("dns/delete/$zone->name/$id"));
    }

    public function marks(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    private function body(Zone $zone, Rec $rec): array
    {
        $body = ['name' => $rec->within($zone->name), 'type' => $rec->type, 'ttl' => $rec->ttl, 'notes' => (string) $rec->mark];
        if ($rec->type === 'SRV') {
            [$priority, $weight, $port, $target] = $rec->srv();

            return $body + ['content' => "$weight $port $target", 'prio' => $priority];
        }

        return $body + ['content' => $rec->content];
    }

    /**
     * Porkbun takes records also for a domain whose name servers are somewhere else, and only warns: nobody would ever see them.
     * A key that may not ask for the name servers tells nothing, so nothing is claimed then.
     */
    private function isElsewhere(string $name): bool
    {
        try {
            $servers = $this->ask("domain/getNs/$name")['ns'] ?? [];
        } catch (Trouble) {
            return false;
        }

        return $servers !== [] && ! array_all($servers, fn (mixed $one): bool => str_ends_with(rtrim(strtolower((string) $one), '.'), '.ns.porkbun.com'));
    }

    /** @return array<string, mixed> */
    private function ask(string $path, array $body = []): array
    {
        $answer = $this->send('POST', self::API.$path, ['json' => ['apikey' => $this->keys['key'], 'secretapikey' => $this->keys['token']] + $body]);
        if ($answer->json('status') !== 'SUCCESS') {
            throw $this->trouble($answer);
        }

        return $answer->json();
    }

    protected function trouble(Response $answer): Trouble
    {
        $said = parent::trouble($answer)->said;
        $code = (string) $answer->json('code');

        return match (true) {
            str_starts_with($code, 'INVALID_API_KEYS') => new Trouble('key', $said),
            in_array($code, ['API_ACCESS_DISABLED', 'DOMAIN_NOT_ALLOWED'], true) => new Trouble('rights', $said),
            in_array($code, ['INVALID_DOMAIN', 'DOMAIN_NOT_FOUND', 'DOMAIN_NOT_REGISTERED', 'RECORD_NOT_FOUND', 'INVALID_RECORD_ID'], true) => new Trouble('gone', $said),
            $code === 'DUPLICATE_RECORD' => new Trouble('taken', $said),
            str_starts_with($code, 'RATE_LIMIT') => new Trouble('busy', $said, min(3600, max(5, (int) $answer->header('Retry-After') ?: 60))),
            default => parent::trouble($answer),
        };
    }
}
