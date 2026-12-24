<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/** Europe only. https://docs.ovhcloud.com/en/guides/manage-and-operate/api/first-steps and https://eu.api.ovh.com/console */
final class Ovh extends Provider
{
    public const string NAME = 'OVHcloud';

    public const array FIELDS = ['key' => true, 'token' => true, 'consumer' => true];

    private const string API = 'https://eu.api.ovh.com/1.0/domain/zone/';

    /** Whether a question for a zone was not allowed. A key for one zone may not ask about the names below it. */
    private bool $refused = false;

    public function zone(string $domain): Zone
    {
        try {
            return parent::zone($domain);
        } catch (Trouble $trouble) {
            throw $trouble->why === 'zone' && $this->refused ? new Trouble('rights', $trouble->said) : $trouble;
        }
    }

    protected function find(string $name): ?Zone
    {
        try {
            // Every zone has name servers. SOA is not a kind of record that this API knows.
            return $this->maybe(fn () => $this->ask('GET', "$name/record?fieldType=NS")) === null ? null : new Zone($name, $name, 60);
        } catch (Trouble $trouble) {
            if ($trouble->why !== 'rights') {
                throw $trouble;
            }
            $this->refused = true;

            return null;
        }
    }

    public function at(Zone $zone, string $host): array
    {
        // An earlier change was made but never shown to the world.
        Cache::has($this->unpublished($zone)) && $this->publish($zone);
        $all = [];
        foreach ($this->ask('GET', "$zone->name/record?subDomain=".rawurlencode(Rec::cut($host, $zone->name))) as $id) {
            $one = $this->maybe(fn () => $this->ask('GET', "$zone->name/record/$id"));
            if ($one !== null) {
                $all[] = new Rec($one['fieldType'], (($one['subDomain'] ?? '') === '' ? '' : $one['subDomain'].'.').$zone->name, $one['target'], (int) ($one['ttl'] ?? 0), (string) $one['id']);
            }
        }

        return array_values(array_filter($all, fn (Rec $rec): bool => $rec->host === $host));
    }

    /** One question for each record would be needed. */
    public function all(Zone $zone): null
    {
        return null;
    }

    public function create(Zone $zone, Rec $rec): string
    {
        $id = (string) $this->ask('POST', "$zone->name/record", ['fieldType' => $rec->type, 'subDomain' => $rec->within($zone->name), 'target' => $rec->value(), 'ttl' => $rec->ttl])['id'];
        try {
            $this->publish($zone);
        } catch (Trouble $trouble) {
            // The record is there, only the world does not know yet.
            throw new Trouble($trouble->why, $trouble->said, $trouble->wait, $id);
        }

        return $id;
    }

    public function update(Zone $zone, string $id, Rec $rec): string
    {
        $this->ask('PUT', "$zone->name/record/$id", ['subDomain' => $rec->within($zone->name), 'target' => $rec->value(), 'ttl' => $rec->ttl]);
        $this->publish($zone);

        return $id;
    }

    public function remove(Zone $zone, string $id): void
    {
        $this->maybe(fn () => $this->ask('DELETE', "$zone->name/record/$id"));
        $this->publish($zone);
    }

    /** OVHcloud shows a change to the world only after this. */
    private function publish(Zone $zone): void
    {
        Cache::forever($this->unpublished($zone), true);
        $this->ask('POST', "$zone->name/refresh");
        Cache::forget($this->unpublished($zone));
    }

    private function unpublished(Zone $zone): string
    {
        return "subdomains:unpublished:$zone->name";
    }

    /** @return array<mixed> */
    private function ask(string $method, string $path, ?array $json = null): array
    {
        $url = self::API.$path;
        $body = $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        // OVHcloud refuses a signature whose time is off, so the time is the one its own clock says.
        $now = (string) (time() + Cache::remember('subdomains:ovh:clock', 3600, fn (): int => (int) $this->send('GET', 'https://eu.api.ovh.com/1.0/auth/time')->body() - time()));
        $answer = $this->send($method, $url, ($body === '' ? [] : ['body' => $body]) + ['headers' => [
            'Content-Type' => 'application/json',
            'X-Ovh-Application' => $this->keys['key'],
            'X-Ovh-Consumer' => $this->keys['consumer'],
            'X-Ovh-Timestamp' => $now,
            'X-Ovh-Signature' => '$1$'.sha1(implode('+', [$this->keys['token'], $this->keys['consumer'], $method, $url, $body, $now])),
        ]]);

        return (array) $answer->json();
    }

    /** OVHcloud answers 403 for a wrong key as well as for a missing right; its errorCode tells them apart. */
    protected function trouble(Response $answer): Trouble
    {
        $trouble = parent::trouble($answer);
        // For a key it does not know at all there is no errorCode, only a sentence.
        $wrong = in_array($answer->json('errorCode'), ['INVALID_KEY', 'INVALID_CREDENTIAL', 'NOT_CREDENTIAL', 'INVALID_SIGNATURE'], true)
            || in_array($answer->json('message'), ['This application key is invalid', 'This credential does not exist'], true);

        return $wrong ? new Trouble('key', $trouble->said) : $trouble;
    }
}
