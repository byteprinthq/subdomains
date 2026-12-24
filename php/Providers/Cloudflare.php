<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\Response;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** https://developers.cloudflare.com/api/resources/dns/subresources/records/ */
final class Cloudflare extends Provider
{
    public const string NAME = 'Cloudflare';

    private const string API = 'https://api.cloudflare.com/client/v4';

    protected function find(string $name): ?Zone
    {
        try {
            $zones = $this->ask('GET', '/zones', query: ['name' => $name])['result'] ?? [];
        } catch (Trouble $trouble) {
            // Cloudflare answers a wrong token and one with too few rights much alike. A second question tells them apart.
            throw $trouble->why === 'rights' && ! $this->isAlive() ? new Trouble('key', $trouble->said) : $trouble;
        }
        foreach ($zones as $zone) {
            if (($zone['name'] ?? '') === $name) {
                return new Zone($zone['id'], $name, 60, ($zone['status'] ?? 'active') === 'active' ? null : 'pending');
            }
        }

        return null;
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
        return (string) $this->ask('POST', "/zones/$zone->id/dns_records", json: $this->body($rec))['result']['id'];
    }

    public function update(Zone $zone, string $id, Rec $rec): string
    {
        return (string) $this->ask('PATCH', "/zones/$zone->id/dns_records/$id", json: $this->body($rec))['result']['id'];
    }

    public function remove(Zone $zone, string $id): void
    {
        $this->maybe(fn () => $this->ask('DELETE', "/zones/$zone->id/dns_records/$id"));
    }

    public function marks(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    private function body(Rec $rec): array
    {
        $body = ['type' => $rec->type, 'name' => $rec->host, 'ttl' => $rec->ttl, 'comment' => (string) $rec->mark];
        if ($rec->type === 'SRV') {
            [$priority, $weight, $port, $target] = $rec->srv();

            return $body + ['data' => ['priority' => $priority, 'weight' => $weight, 'port' => $port, 'target' => $target]];
        }

        // Cloudflare's proxy carries websites only. Behind it, no game would answer.
        return $body + ['content' => $rec->content, 'proxied' => false];
    }

    /**
     * @param  array<string, string>  $query
     * @return list<Rec>
     */
    private function pages(Zone $zone, array $query): array
    {
        $all = [];
        for ($page = 1; $page <= 500; $page++) {
            $answer = $this->ask('GET', "/zones/$zone->id/dns_records", query: $query + ['page' => $page, 'per_page' => 500, 'order' => 'name']);
            foreach ($answer['result'] ?? [] as $one) {
                $data = $one['data'] ?? [];
                $content = $one['type'] === 'SRV' && isset($data['target']) ? "{$data['priority']} {$data['weight']} {$data['port']} {$data['target']}" : (string) ($one['content'] ?? '');
                $all[] = new Rec($one['type'], $one['name'], $content, (int) ($one['ttl'] ?? 0), $one['id'], $one['comment'] ?? null);
            }
            if ($page >= (int) ($answer['result_info']['total_pages'] ?? 1)) {
                break;
            }
        }

        return $all;
    }

    private function isAlive(): bool
    {
        // A token of an account (cfat_) is checked under its account, which we do not learn from a refusal. It is not called wrong:
        // Cloudflare's own words, shown beside ours, say what it was.
        if (str_starts_with($this->keys['token'], 'cfat_')) {
            return true;
        }
        try {
            return ($this->ask('GET', '/user/tokens/verify')['result']['status'] ?? '') === 'active';
        } catch (Trouble $trouble) {
            if (in_array($trouble->why, ['away', 'busy'], true)) {
                throw $trouble;
            }

            return false;
        }
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $answer = $this->send($method, self::API.$path, array_filter(['query' => $query, 'json' => $json]) + ['headers' => ['Authorization' => 'Bearer '.$this->keys['token']]]);
        if ($answer->json('success') !== true) {
            throw $this->trouble($answer);
        }

        return $answer->json();
    }

    protected function said(Response $answer): string
    {
        return implode(' ', array_filter(array_map(fn (mixed $one): string => (string) ($one['message'] ?? ''), (array) $answer->json('errors'))));
    }

    protected function trouble(Response $answer): Trouble
    {
        $trouble = parent::trouble($answer);
        if ($trouble->why !== 'refused') {
            return $trouble;
        }
        $said = $trouble->said;

        return match (true) {
            (bool) preg_match('/already exists/i', $said) => new Trouble('taken', $said),
            // A token with letters that no token has is a bad request for Cloudflare, not a wrong key.
            (bool) preg_match('/invalid request headers|invalid format for authorization/i', $said) => new Trouble('key', $said),
            default => $trouble,
        };
    }
}
