<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\Response;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** https://desec.readthedocs.io/en/latest/dns/rrsets.html */
final class Desec extends Sets
{
    public const string NAME = 'deSEC';

    private const string API = 'https://desec.io/api/v1/domains/';

    protected function find(string $name): ?Zone
    {
        $found = $this->maybe(fn () => $this->ask('GET', "$name/")->json());

        return $found === null ? null : new Zone($name, $name, (int) ($found['minimum_ttl'] ?? 3600));
    }

    protected function sets(Zone $zone, ?string $host): array
    {
        $query = $host === null ? ['cursor' => ''] : ['subname' => Rec::cut($host, $zone->name)];
        $sets = [];
        for ($page = 0; $page < 200; $page++) {
            $answer = $this->ask('GET', "$zone->name/rrsets/", $query);
            foreach ((array) $answer->json() as $one) {
                $sets[] = ['type' => $one['type'], 'host' => $one['name'], 'ttl' => (int) $one['ttl'], 'values' => $one['records']];
            }
            // The next page stands in a header. Only its cursor is taken from there, never the address.
            if ($host !== null || ! preg_match('/<([^>]+)>;\s*rel="next"/', $answer->header('Link'), $next)) {
                break;
            }
            parse_str((string) parse_url($next[1], PHP_URL_QUERY), $query);
            $query = ['cursor' => (string) ($query['cursor'] ?? '')];
        }

        return $sets;
    }

    protected function make(Zone $zone, Rec $rec, array $values): void
    {
        $this->ask('POST', "$zone->name/rrsets/", json: ['subname' => $rec->within($zone->name), 'type' => $rec->type, 'ttl' => $rec->ttl, 'records' => $values]);
    }

    protected function put(Zone $zone, Rec $rec, array $values): void
    {
        $this->ask('PATCH', $this->path($zone, $rec), json: ['records' => $values] + ($rec->ttl > 0 ? ['ttl' => $rec->ttl] : []));
    }

    protected function drop(Zone $zone, Rec $rec): void
    {
        $this->ask('DELETE', $this->path($zone, $rec));
    }

    private function path(Zone $zone, Rec $rec): string
    {
        return "$zone->name/rrsets/".($rec->within($zone->name) ?: '@')."/$rec->type/";
    }

    private function ask(string $method, string $path, array $query = [], ?array $json = null): Response
    {
        return $this->send($method, self::API.$path, ($query === [] ? [] : ['query' => $query]) + ($json === null ? [] : ['json' => $json]) + ['headers' => ['Authorization' => 'Token '.$this->keys['token']]]);
    }

    protected function said(Response $answer): string
    {
        $body = $answer->json();
        $words = [];
        is_array($body) && array_walk_recursive($body, function (mixed $one) use (&$words): void {
            $words[] = (string) $one;
        });

        return implode(' ', $words);
    }

    protected function trouble(Response $answer): Trouble
    {
        $trouble = parent::trouble($answer);

        return $trouble->why === 'refused' && preg_match('/already exist|conflict/i', $trouble->said) ? new Trouble('taken', $trouble->said) : $trouble;
    }
}
