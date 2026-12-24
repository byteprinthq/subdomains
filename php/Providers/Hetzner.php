<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** The DNS of the Hetzner Console. Tokens of the old DNS Console do not work here. https://docs.hetzner.cloud/reference/cloud#zone-rrsets */
final class Hetzner extends Sets
{
    public const string NAME = 'Hetzner';

    private const string API = 'https://api.hetzner.cloud/v1/';

    /** Seconds to wait before each look at a change that Hetzner still works on. Together they stay below the time a job has. */
    private const array WAITS = [1, 1, 2, 3, 5];

    /** @var array<string, string> the notes of the records seen last, so that those of others stay when a set is written again */
    private array $notes = [];

    public function marks(): bool
    {
        return true;
    }

    protected function find(string $name): ?Zone
    {
        $zone = $this->maybe(fn () => $this->ask('GET', $name))['zone'] ?? null;

        return $zone === null ? null : new Zone((string) $zone['id'], $name, 60, ($zone['mode'] ?? 'primary') === 'primary' ? null : 'locked');
    }

    protected function sets(Zone $zone, ?string $host): array
    {
        $query = $host === null ? [] : ['name' => Rec::cut($host, $zone->name) ?: '@'];
        $sets = [];
        for ($page = 1; $page !== null && $page <= 1000; $page = $answer['meta']['pagination']['next_page'] ?? null) {
            $answer = $this->ask('GET', "$zone->id/rrsets", $query + ['page' => $page, 'per_page' => 50]);
            foreach ($answer['rrsets'] ?? [] as $one) {
                $at = ($one['name'] === '@' ? '' : $one['name'].'.').$zone->name;
                foreach ($one['records'] as $line) {
                    $rec = new Rec($one['type'], $at, $line['value']);
                    $this->notes["$rec->type $rec->host {$rec->value()}"] = (string) ($line['comment'] ?? '');
                }
                $sets[] = ['type' => $one['type'], 'host' => $at, 'ttl' => (int) ($one['ttl'] ?? 0), 'values' => array_column($one['records'], 'value'), 'notes' => array_map(fn (array $line): string => (string) ($line['comment'] ?? ''), $one['records'])];
            }
        }

        return $sets;
    }

    protected function make(Zone $zone, Rec $rec, array $values): void
    {
        $this->ask('POST', "$zone->id/rrsets", json: ['name' => $rec->within($zone->name) ?: '@', 'type' => $rec->type, 'ttl' => $rec->ttl, 'records' => $this->lines($rec, $values)]);
    }

    protected function put(Zone $zone, Rec $rec, array $values): void
    {
        $this->ask('POST', $this->path($zone, $rec).'/actions/set_records', json: ['records' => $this->lines($rec, $values)]);
        if ($rec->ttl > 0) {
            $this->ask('POST', $this->path($zone, $rec).'/actions/change_ttl', json: ['ttl' => $rec->ttl]);
        }
    }

    protected function drop(Zone $zone, Rec $rec): void
    {
        $this->ask('DELETE', $this->path($zone, $rec));
    }

    private function path(Zone $zone, Rec $rec): string
    {
        return "$zone->id/rrsets/".($rec->within($zone->name) ?: '@')."/$rec->type";
    }

    /** @return list<array{value: string, comment?: string}> */
    private function lines(Rec $rec, array $values): array
    {
        return array_map(function (string $value) use ($rec): array {
            $note = $value === $rec->value() && $rec->mark !== null ? $rec->mark : $this->notes["$rec->type $rec->host $value"] ?? '';

            return ['value' => $value] + ($note === '' ? [] : ['comment' => $note]);
        }, $values);
    }

    /** Their codes say more than the status: a full zone comes as 403, "please try again" as 409. */
    protected function trouble(Response $answer): Trouble
    {
        $trouble = parent::trouble($answer);

        return match ($answer->json('error.code')) {
            'resource_limit_exceeded' => new Trouble('full', $trouble->said),
            'conflict' => new Trouble('busy', $trouble->said, 10),
            default => $trouble,
        };
    }

    /** @return array<string, mixed> */
    private function ask(string $method, string $path, array $query = [], ?array $json = null): array
    {
        $answer = $this->call($method, "zones/$path", $query, $json);
        // A change is only taken on: it is done when its action says so, and until then the set is locked.
        isset($answer['action']) && $this->finish($answer['action']);

        return $answer;
    }

    /** @param array{id: int, status: string, error?: array{code?: string, message?: string}|null} $action */
    private function finish(array $action): void
    {
        foreach (self::WAITS as $seconds) {
            if ($action['status'] !== 'running') {
                break;
            }
            Sleep::for($seconds)->seconds();
            $action = $this->call('GET', "actions/{$action['id']}")['action'];
        }
        if ($action['status'] === 'running') {
            // Not known how it ends. The next run compares what is there.
            throw new Trouble('busy', wait: 30);
        }
        if ($action['status'] !== 'success') {
            $said = mb_substr((string) ($action['error']['message'] ?? $action['error']['code'] ?? ''), 0, 300);
            throw new Trouble(($action['error']['code'] ?? '') === 'resource_limit_exceeded' ? 'full' : 'refused', $said);
        }
    }

    /** @return array<string, mixed> */
    private function call(string $method, string $path, array $query = [], ?array $json = null): array
    {
        return (array) $this->send($method, self::API.$path, array_filter(['query' => $query, 'json' => $json]) + ['headers' => ['Authorization' => 'Bearer '.$this->keys['token']]])->json();
    }
}
