<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * @property int $id
 * @property int $domain_id
 * @property string $label
 * @property int|null $server_id
 * @property string $server_name
 * @property int|null $allocation_id
 * @property string $state
 * @property string|null $problem
 * @property string|null $said
 * @property string|null $done
 * @property int $tries
 * @property Domain $domain
 * @property Server|null $server
 */
final class Name extends Model
{
    protected $table = 'subdomains_names';

    protected $guarded = [];

    protected $casts = ['due_at' => 'immutable_datetime', 'tries' => 'integer', 'domain_id' => 'integer', 'server_id' => 'integer', 'allocation_id' => 'integer'];

    /** @return BelongsTo<Domain, $this> */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<Allocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(Allocation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Made, $this> */
    public function made(): HasMany
    {
        return $this->hasMany(Made::class);
    }

    /** Names the owner should look at. */
    public static function troubled(\Illuminate\Database\Eloquent\Builder $names): void
    {
        $names->where(fn ($either) => $either->whereIn('state', ['problem', 'waiting'])->orWhereNotNull('problem'));
    }

    /** How it stands, for people. A new name is made, one that worked before is changed. */
    public function phase(): string
    {
        return $this->state !== 'new' ? $this->state : ($this->done === null ? 'making' : 'changing');
    }

    public function host(): string
    {
        return "$this->label.{$this->domain->name}";
    }

    /** The name as a person reads it. */
    public function shown(): string
    {
        return Label::shown($this->label).'.'.Label::shown($this->domain->name);
    }

    /** The allocation it leads to. One that no longer belongs to the server does not count. */
    public function way(): ?Allocation
    {
        if ($this->server === null) {
            return null;
        }

        return $this->allocation !== null && $this->allocation->server_id === $this->server_id ? $this->allocation : $this->server->allocation;
    }
}
