<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\Response;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** https://bunny.net/docs/api-reference/core/dns-zone/list-dns-zones */
final class Bunny extends Provider
{
    public const string NAME = 'bunny.net';

    private const string API = 'https://api.bunny.net/dnszone';

    /** They write a kind of record as a number. Those not listed here are no business of ours, but they are in the way all the same. */
    private const array TYPES = [0 => 'A', 1 => 'AAAA', 2 => 'CNAME', 3 => 'TXT', 4 => 'MX', 5 => 'REDIRECT', 6 => 'FLATTEN', 7 => 'PULLZONE', 8 => 'SRV', 9 => 'CAA', 10 => 'PTR', 11 => 'SCRIPT', 12 => 'NS', 13 => 'SVCB', 14 => 'HTTPS', 15 => 'TLSA'];

    public function marks(): bool
    {
        return true;
    }

    protected function find(string $name): ?Zone
    {
        // The search also finds names that only contain this one.
        for ($page = 1; $page <= 100; $page++) {
            $answer = $this->ask('GET', '', ['search' => $name, 'page' => $page, 'perPage' => 1000, 'view' => 1]);
            $one = array_find($answer['Items'] ?? [], fn (array $one): bool => Rec::name($one['Domain']) === $name);
            if ($one !== null) {
                return new Zone((string) $one['Id'], $name, 60, ($one['NameserversDetected'] ?? null) === false ? 'elsewhere' : null);
            }
            if (! ($answer['HasMoreItems'] ?? false)) {
                return null;
            }
        }

        return null;
    }

    public function at(Zone $zone, string $host): array
    {
        return array_values(array_filter($this->all($zone), fn (Rec $rec): bool => $rec->host === $host));
    }

    public function all(Zone $zone): array
    {
        return array_map(fn (array $one): Rec => $this->rec($zone, $one), array_values($this->ask('GET', "/$zone->id")['Records'] ?? []));
    }

    public function create(Zone $zone, Rec $rec): string
    {
        return (string) $this->ask('PUT', "/$zone->id/records", json: $this->body($zone, $rec))['Id'];
    }

    public function update(Zone $zone, string $id, Rec $rec): string
    {
        $this->ask('POST', "/$zone->id/records/$id", json: ['Id' => (int) $id] + $this->body($zone, $rec));

        return $id;
    }

    public function remove(Zone $zone, string $id): void
    {
        $this->maybe(fn () => $this->ask('DELETE', "/$zone->id/records/$id"));
    }

    private function rec(Zone $zone, array $one): Rec
    {
        $type = self::TYPES[$one['Type']] ?? 'TYPE'.$one['Type'];
        $name = trim((string) ($one['Name'] ?? ''), '@');
        $content = match ($type) {
            'SRV' => implode(' ', [(int) ($one['Priority'] ?? 0), (int) ($one['Weight'] ?? 0), (int) ($one['Port'] ?? 0), $one['Value'] ?? '']),
            'MX' => (int) ($one['Priority'] ?? 0).' '.($one['Value'] ?? ''),
            default => (string) ($one['Value'] ?? ''),
        };

        return new Rec($type, ($name === '' ? '' : "$name.").$zone->name, $content, (int) ($one['Ttl'] ?? 0), (string) $one['Id'], $one['Comment'] ?? null);
    }

    /** @return array<string, mixed> */
    private function body(Zone $zone, Rec $rec): array
    {
        $body = ['Type' => array_search($rec->type, self::TYPES, true), 'Name' => $rec->within($zone->name), 'Ttl' => $rec->ttl, 'Comment' => (string) $rec->mark];
        if ($rec->type === 'SRV') {
            [$priority, $weight, $port, $target] = $rec->srv();

            return $body + ['Value' => $target, 'Priority' => $priority, 'Weight' => $weight, 'Port' => $port];
        }

        return $body + ['Value' => $rec->content];
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path, array $query = [], ?array $json = null): array
    {
        return (array) $this->send($method, self::API.$path, ['headers' => ['AccessKey' => $this->key('token')]] + ($query === [] ? [] : ['query' => $query]) + ($json === null ? [] : ['json' => $json]))->json();
    }

    protected function said(Response $answer): string
    {
        return (string) ($answer->json('Message') ?? '');
    }

    /** 409 means here that somebody else is just changing the zone. */
    protected function trouble(Response $answer): Trouble
    {
        $trouble = parent::trouble($answer);

        return $answer->status() === 409 ? new Trouble('busy', $trouble->said, 5) : $trouble;
    }
}
