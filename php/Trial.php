<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Database\Eloquent\Model;
use Subdomains\Providers\Provider;

/**
 * The record a test of a key makes. It is written down before it is made and forgotten only when the provider no longer has it, so that
 * nothing of a test stays behind unseen. Its host is drawn by chance (64 bits), so whatever stands there is ours.
 *
 * @property int $id
 * @property string $provider
 * @property array<string, string> $keys
 * @property array<string, mixed> $zone
 * @property string $domain
 * @property string $host
 * @property string|null $problem
 * @property string|null $said
 * @property int $tries
 */
final class Trial extends Model
{
    /** An address reserved for documentation (RFC 5737). It leads nowhere. */
    public const string ADDRESS = '192.0.2.1';

    protected $table = 'subdomains_trials';

    protected $guarded = [];

    protected $hidden = ['keys'];

    protected $casts = ['keys' => 'encrypted:array', 'zone' => 'array', 'tries' => 'integer', 'due_at' => 'immutable_datetime'];

    /** @param array<string, string> $keys */
    public static function start(string $provider, array $keys, Zone $zone, string $domain): self
    {
        // Should the process die in the middle, the schedule finds it.
        return self::query()->create(['provider' => $provider, 'keys' => $keys, 'zone' => (array) $zone, 'domain' => $domain, 'host' => 'byteprint-test-'.bin2hex(random_bytes(8)).".$domain", 'due_at' => now()->addMinutes(3)]);
    }

    public function area(): Zone
    {
        return new Zone($this->zone['id'], $this->zone['name'], $this->zone['least'], $this->zone['note'] ?? null);
    }

    /** Takes the record away and makes sure that it is gone. */
    public function clear(Provider $dns): void
    {
        $zone = $this->area();
        $ours = fn (): array => array_filter($dns->at($zone, $this->host), fn (Rec $rec): bool => $rec->type === 'A' && $rec->content === self::ADDRESS);
        foreach ($ours() as $rec) {
            $dns->remove($zone, (string) $rec->id);
        }
        if ($ours() !== []) {
            throw new Trouble('refused');
        }
    }

    /** The same, later: with the key the domain has by now, because the owner may have mended it, else with the one of the test. */
    public function tryClear(): ?Trouble
    {
        $domain = Domain::query()->where(['name' => $this->domain, 'provider' => $this->provider])->first();
        $keys = $domain !== null && $domain->zone['id'] === $this->zone['id'] ? $domain->keys : $this->keys;
        try {
            $this->clear(new (Provider::ALL[$this->provider])($keys));
            $this->delete();
        } catch (Trouble $trouble) {
            $this->put($trouble);

            return $trouble;
        }

        return null;
    }

    public function put(Trouble $trouble): void
    {
        $this->update(['problem' => $trouble->why === 'gone' ? 'zone' : $trouble->why, 'said' => $trouble->said ?: null, 'tries' => $this->tries + 1, 'due_at' => now()->addSeconds(max($trouble->wait, min(21600, 120 * 2 ** min($this->tries, 10))))]);
    }

    /** What is due, by the run of every minute. */
    public static function sweep(): void
    {
        foreach (self::query()->where('due_at', '<=', now())->orderBy('due_at')->limit(5)->get() as $trial) {
            $trial->tryClear();
        }
    }
}
