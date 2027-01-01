<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/**
 * One DNS provider. To add another: extend this class, fill in the six methods and put it into ALL below. The words for its guide are in
 * resources/lang/<language>/providers.php. tests/providers.php runs every provider through the same questions.
 *
 * Every method throws Trouble when the provider says no.
 */
abstract class Provider
{
    /** @var array<string, class-string<self>> */
    public const array ALL = [
        'cloudflare' => Cloudflare::class,
        'desec' => Desec::class,
        'hetzner' => Hetzner::class,
        'bunny' => Bunny::class,
        'digitalocean' => DigitalOcean::class,
        'porkbun' => Porkbun::class,
        'ovh' => Ovh::class,
        'powerdns' => PowerDns::class,
    ];

    public const string NAME = '';

    /** What the owner fills in. True: a secret, never shown again. */
    public const array FIELDS = ['token' => true];

    /** @param array<string, string> $keys */
    final public function __construct(protected readonly array $keys) {}

    /** Nobody can save a domain without its keys, but a copy of the database that was brought back may have one: that is said, and is no fault of the code. */
    protected function key(string $field): string
    {
        return ($this->keys[$field] ?? '') !== '' ? $this->keys[$field] : throw new Trouble('key');
    }

    /** The zone with exactly this name, or null when this key does not reach one. */
    abstract protected function find(string $name): ?Zone;

    /**
     * Every record of any kind on exactly this host.
     *
     * @return list<Rec>
     */
    abstract public function at(Zone $zone, string $host): array;

    /**
     * Every record of the zone, or null when that would take too many questions.
     *
     * @return list<Rec>|null
     */
    abstract public function all(Zone $zone): ?array;

    /** Makes one record and returns what the provider calls it. */
    abstract public function create(Zone $zone, Rec $rec): string;

    /** Changes one record that we made and returns its name, which may be a new one. */
    abstract public function update(Zone $zone, string $id, Rec $rec): string;

    /** Removes one record that we made. Gone already is as good. */
    abstract public function remove(Zone $zone, string $id): void;

    /** Whether records can carry a note that says who made them. */
    public function marks(): bool
    {
        return false;
    }

    /** Whether what stands there now is still the record we made. Its number says so. */
    public function isOurs(Rec $there, ?string $mark): bool
    {
        return true;
    }

    /** The zone a domain belongs to: the longest one that the key reaches. */
    public function zone(string $domain): Zone
    {
        $parts = explode('.', $domain);
        while (count($parts) >= 2) {
            if ($zone = $this->find(implode('.', $parts))) {
                return $zone;
            }
            array_shift($parts);
        }
        throw new Trouble('zone');
    }

    /**
     * @param array{query?: array<string, mixed>, json?: mixed, body?: string, headers?: array<string, string>} $more
     */
    protected function send(string $method, string $url, array $more = []): Response
    {
        $headers = ($more['headers'] ?? []) + ['User-Agent' => 'Bloxent-Subdomains/1.0', 'Accept' => 'application/json'];
        unset($more['headers']);
        try {
            $answer = Http::withHeaders($headers)->timeout(15)->connectTimeout(5)
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_MAXFILESIZE => 32 * 1024 * 1024]])
                ->send($method, $url, $more);
        } catch (ConnectionException) {
            throw new Trouble('away');
        }
        if ($answer->successful()) {
            return $answer;
        }
        throw $this->trouble($answer);
    }

    protected function trouble(Response $answer): Trouble
    {
        $said = mb_substr(trim($this->said($answer)), 0, 300);

        return match (true) {
            $answer->status() === 401 => new Trouble('key', $said),
            $answer->status() === 403 => new Trouble('rights', $said),
            $answer->status() === 404 => new Trouble('gone', $said),
            $answer->status() === 409 => new Trouble('taken', $said),
            $answer->status() === 423, $answer->status() === 429 => new Trouble('busy', $said, min(3600, max(5, (int) $answer->header('Retry-After') ?: 60))),
            $answer->status() >= 500, $answer->status() < 400 => new Trouble('away', $said),
            (bool) preg_match('/quota|limit (has been )?(exceeded|reached)|too many records/i', $said) => new Trouble('full', $said),
            default => new Trouble('refused', $said),
        };
    }

    /** The provider's own words about what went wrong. */
    protected function said(Response $answer): string
    {
        $body = $answer->json();

        return is_array($body) ? (string) (data_get($body, 'message') ?? data_get($body, 'detail') ?? data_get($body, 'error.message') ?? data_get($body, 'error') ?? '') : '';
    }

    /** Runs a question whose "not found" is an answer. */
    protected function maybe(callable $ask): mixed
    {
        try {
            return $ask();
        } catch (Trouble $trouble) {
            if ($trouble->why === 'gone') {
                return null;
            }
            throw $trouble;
        }
    }
}
