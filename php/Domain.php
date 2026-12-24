<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pterodactyl\Models\Server;
use Subdomains\Providers\Provider;

/**
 * @property int $id
 * @property string $name
 * @property string $provider
 * @property array<string, string> $keys
 * @property array<string, mixed> $zone
 * @property array<string, mixed> $rules
 * @property string|null $problem
 * @property string|null $said
 * @property bool $going
 */
final class Domain extends Model
{
    protected $table = 'subdomains_domains';

    protected $guarded = [];

    protected $hidden = ['keys'];

    protected $casts = ['keys' => 'encrypted:array', 'zone' => 'array', 'rules' => 'array', 'going' => 'boolean', 'checked_at' => 'immutable_datetime'];

    public const array RULES = [
        // New names can be made.
        'open' => true,
        // Names one server may have on this domain. 0: as many as it likes.
        'limit' => 1,
        'min' => 3,
        'max' => 32,
        // Letters of other writings than a to z.
        'international' => false,
        // A regular expression the whole name has to fit, for owners who want one.
        'pattern' => '',
        'ready' => true,
        'blocked' => [],
        'ttl' => 300,
        // Empty: all of them.
        'eggs' => [],
        'nodes' => [],
        // The address to use for a node whose own addresses cannot be reached from outside, by the number of the node.
        'targets' => [],
        // Take the records away while a server is suspended.
        'suspended' => true,
    ];

    /** @return HasMany<Name, $this> */
    public function names(): HasMany
    {
        return $this->hasMany(Name::class);
    }

    public function rule(string $key): mixed
    {
        return $this->rules[$key] ?? self::RULES[$key];
    }

    public function dns(): Provider
    {
        return new (Provider::ALL[$this->provider])($this->keys);
    }

    public function area(): Zone
    {
        return new Zone($this->zone['id'], $this->zone['name'], $this->zone['least'], $this->zone['note'] ?? null);
    }

    public function covers(Server $server): bool
    {
        [$eggs, $nodes] = [$this->rule('eggs'), $this->rule('nodes')];

        return ! $this->going && ($eggs === [] || in_array($server->egg_id, $eggs, true)) && ($nodes === [] || in_array($server->node_id, $nodes, true));
    }
}
