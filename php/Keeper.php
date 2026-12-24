<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Subdomains\Providers\Provider;
use Throwable;

/**
 * Makes the records at a provider be what they should be. Only records in subdomains_records are changed or removed; whatever else is on a
 * domain stays as it is, also when it stands where one of ours should be.
 */
final class Keeper
{
    /** Minutes until the next try. */
    private const array AGAIN = [1, 2, 5, 15, 30, 60];

    /** Hours after which the records of a domain are compared with the provider although nothing changed here. */
    private const int COMPARE = 6;

    /** When everything was looked at last: kept for a little under five minutes, so the fifth minute looks again. */
    public const string LOOKED = 'subdomains:looked';

    /**
     * Whether nothing of anybody stands on the hosts this name would need. Asks the provider.
     *
     * @param list<string> $hosts
     */
    public function isFree(Domain $domain, array $hosts): bool
    {
        $dns = $domain->dns();
        foreach ($hosts as $host) {
            if ($dns->at($domain->area(), $host) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Brings one name in order. False when somebody else is at it.
     *
     * @param array<string, list<Rec>>|null $all every record of the zone by host, when they were fetched already
     * @param bool|null $claim what the owner said about a record nobody can tell the maker of: ours or not
     */
    public function settle(Name $name, ?array $all = null, ?bool $claim = null): bool
    {
        $lock = $this->lock($name);
        if (! $lock->get()) {
            return false;
        }
        try {
            $name = Name::query()->with(['domain', 'server.egg', 'server.allocation', 'allocation'])->find($name->id);
            if ($name === null) {
                return true;
            }
            $this->forgetLostAllocation($name);
            $wanted = Wanted::of($name);
            try {
                $blocked = $this->arrange($name, $wanted, $all, $claim);
                $this->finish($name, $wanted, $blocked);
            } catch (Trouble $trouble) {
                $this->later($name, $trouble);
                throw $trouble;
            }
        } finally {
            $lock->release();
        }

        return true;
    }

    /** The same, for places where the provider's troubles are only noted. */
    public function trySettle(Name $name, ?array $all = null, ?bool $claim = null): ?Trouble
    {
        try {
            $this->settle($name, $all, $claim);
        } catch (Trouble $trouble) {
            return $trouble;
        }

        return null;
    }

    /** Held while a name is worked on, so that two workers never make a record twice. */
    public function lock(Name $name): Lock
    {
        return Cache::lock("subdomains:name:$name->id", 120);
    }

    /** @return Trouble|null taken: a record of somebody else stands in the way. unsure: a record may be ours, and only the owner can know */
    private function arrange(Name $name, Wanted $wanted, ?array $all, ?bool $claim): ?Trouble
    {
        $domain = $name->domain;
        $zone = $domain->area();
        $dns = $domain->dns();
        $made = $name->made()->orderBy('id')->get()->all();
        // The list is a little older than this moment. It may only say that all is well; before anything is changed we ask again.
        if ($all !== null && $this->isRight($made, $wanted, $all, $dns)) {
            return null;
        }
        $hosts = array_unique([...array_map(fn (Rec $rec): string => $rec->host, $wanted->records), ...array_map(fn (Made $one): string => $one->host, $made)]);
        $there = [];
        foreach ($hosts as $host) {
            try {
                $found = $dns->at($zone, $host);
            } catch (Trouble $trouble) {
                throw $trouble->why === 'gone' ? new Trouble('zone', $trouble->said) : $trouble;
            }
            foreach ($found as $rec) {
                $there[$rec->id] = $rec;
            }
        }

        // What we know about our own records, compared with what is there.
        $ours = $unsure = [];
        foreach ($made as $one) {
            $now = $there[$one->remote ?? ''] ?? null;
            if ($now !== null && $dns->isOurs($now, $one->mark)) {
                $one->update(['next' => null]);
                $ours[] = $one;

                continue;
            }
            // An answer got lost, so we do not know what became of it. Something on this host that looks the same can still be somebody
            // else's. Our note on it proves that it is ours; without notes only the owner can say.
            $content = $one->next ?? ($one->remote === null ? $one->content : null);
            $like = $content === null ? null : array_find($there, fn (Rec $rec): bool => $rec->same($one->type, $one->host, $content) && (! $dns->marks() || $rec->mark === $one->mark));
            if ($like === null || $claim === false) {
                $one->delete();
            } elseif ($dns->marks() || $claim === true) {
                $one->update(['remote' => $like->id, 'content' => $like->content, 'next' => null]);
                $ours[] = $one;
            } else {
                $unsure[] = "$like->type $like->host $like->content";
            }
        }
        if ($unsure !== []) {
            return new Trouble('unsure', mb_substr(implode(', ', $unsure), 0, 300));
        }
        $others = array_diff_key($there, array_flip(array_map(fn (Made $one): string => (string) $one->remote, $ours)));

        // Each wanted record takes the place of one of ours of the same kind, if there is one.
        $missing = [];
        $changes = [];
        foreach ($wanted->records as $rec) {
            $at = array_find_key($ours, fn (Made $one): bool => $one->type === $rec->type && $one->host === $rec->host);
            if ($at === null) {
                $missing[] = $rec;

                continue;
            }
            $changes[] = [$ours[$at], $rec];
            unset($ours[$at]);
        }
        foreach ($ours as $one) {
            $dns->remove($zone, (string) $one->remote);
            $one->delete();
        }
        foreach ($changes as [$one, $rec]) {
            $now = $there[$one->remote];
            if ($now->content !== $rec->content || ($now->ttl > 0 ? $now->ttl : $one->ttl) !== $rec->ttl) {
                // Written down first, as below.
                $one->update(['next' => $rec->content]);
                $one->remote = $dns->update($zone, (string) $one->remote, $rec->marked($one->mark));
            }
            $one->fill(['content' => $rec->content, 'ttl' => $rec->ttl, 'next' => null])->save();
        }
        if ($missing === []) {
            return null;
        }
        $needed = array_map(fn (Rec $rec): string => $rec->host, $missing);
        if (array_any($others, fn (Rec $rec): bool => in_array($rec->host, $needed, true))) {
            return new Trouble('taken');
        }
        foreach ($missing as $rec) {
            // Nothing stands there. Written down first: should the answer get lost, we know that we were about to make it.
            $mark = "Byteprint Subdomains, name $name->id, ".bin2hex(random_bytes(8));
            $one = $name->made()->create(['type' => $rec->type, 'host' => $rec->host, 'content' => $rec->content, 'ttl' => $rec->ttl, 'mark' => $mark]);
            try {
                $one->update(['remote' => $dns->create($zone, $rec->marked($mark))]);
            } catch (Trouble $trouble) {
                if ($trouble->made !== null) {
                    $one->update(['remote' => $trouble->made]);
                } elseif ($trouble->why !== 'away') {
                    // A clear no: nothing was made.
                    $one->delete();
                }
                if ($trouble->why === 'taken') {
                    return $trouble;
                }
                throw $trouble;
            } catch (Throwable $error) {
                // An answer nobody expected. The record may be there.
                report($error);
                throw new Trouble('away');
            }
        }

        return null;
    }

    /**
     * @param list<Made> $made
     * @param array<string, list<Rec>> $all
     */
    private function isRight(array $made, Wanted $wanted, array $all, Provider $dns): bool
    {
        if (count($made) !== count($wanted->records)) {
            return false;
        }
        foreach ($wanted->records as $rec) {
            $one = array_find($made, fn (Made $one): bool => $rec->same($one->type, $one->host, $one->content) && $one->ttl === $rec->ttl);
            $now = array_find($all[$rec->host] ?? [], fn (Rec $now): bool => $now->id === $one?->remote);
            if ($one === null || $one->next !== null || $now === null || ! $dns->isOurs($now, $one->mark) || ! $rec->same($now->type, $now->host, $now->content) || ($now->ttl > 0 && $now->ttl !== $rec->ttl)) {
                return false;
            }
        }

        return true;
    }

    private function finish(Name $name, Wanted $wanted, ?Trouble $blocked): void
    {
        if ($wanted->state === 'going' && $blocked?->why === 'unsure') {
            // It cannot go before the owner has said whose the record is.
            $name->update(['state' => 'going', 'problem' => 'unsure', 'said' => $blocked->said, 'done' => null, 'due_at' => now()->addHour()]);

            return;
        }
        if ($wanted->state === 'going') {
            $name->delete();
            // The last name takes a domain along that was removed.
            Domain::query()->whereKey($name->domain_id)->where('going', true)->whereDoesntHave('names')->delete();

            return;
        }
        $problem = $blocked?->why ?? $wanted->problem;
        $this->note($name, [
            'state' => $problem === null ? $wanted->state : 'problem', 'problem' => $problem, 'said' => $blocked?->said ?: null, 'tries' => 0,
            'done' => $blocked ? null : $wanted->sum(), 'due_at' => $blocked ? now()->addHour() : null, 'server_name' => $name->server->name,
        ]);
    }

    private function later(Name $name, Trouble $trouble): void
    {
        $wait = max($trouble->wait, 60 * self::AGAIN[min($name->tries, count(self::AGAIN) - 1)]);
        $this->note($name, [
            'state' => match (true) {
                $name->state === 'going', $name->server === null, $name->domain->going => 'going',
                in_array($trouble->why, ['busy', 'away', 'gone'], true) => 'waiting',
                default => 'problem',
            },
            'problem' => $trouble->why === 'gone' ? 'away' : $trouble->why, 'said' => $trouble->said, 'done' => null, 'tries' => $name->tries + 1, 'due_at' => now()->addSeconds($wait),
        ]);
    }

    /**
     * Somebody may have asked for the removal of the name while we were at the provider. That wish is never overwritten.
     *
     * @param array<string, mixed> $values
     */
    private function note(Name $name, array $values): void
    {
        Name::query()->whereKey($name->id)->when($name->state !== 'going', fn ($names) => $names->where('state', '!=', 'going'))->update($values);
        ($now = $name->fresh()) === null || $name->setRawAttributes($now->getAttributes(), true);
    }

    /** An allocation that was taken from the server: from now on the name follows its main address. */
    private function forgetLostAllocation(Name $name): void
    {
        if ($name->allocation_id !== null && $name->server !== null && $name->allocation?->server_id !== $name->server_id) {
            $name->update(['allocation_id' => null]);
            $name->unsetRelation('allocation');
            Activity::event('server:subdomains.moved')->subject($name->server)->property(['name' => $name->shown(), 'address' => (string) $name->server->allocation?->toString()])->log();
        }
    }

    /**
     * The run of every minute: names whose turn it is, names whose server changed without a word to us, and every few hours a comparison of
     * everything with the provider.
     *
     * @return array{looked: int, compared: int}
     */
    public function run(?Domain $only = null, bool $compare = false, ?float $until = null): array
    {
        $count = ['looked' => 0, 'compared' => 0];
        foreach ($only ? [$only] : Domain::query()->orderBy('id')->get() as $domain) {
            if (! $compare && Cache::has("subdomains:rest:$domain->id")) {
                continue;
            }
            $full = $compare || $domain->checked_at === null || $domain->checked_at->lt($domain->problem === null ? now()->subHours(self::COMPARE) : now()->subMinutes(10));
            try {
                $this->runDomain($domain, $full, $count, $until);
            } catch (Trouble $trouble) {
                // Nothing on this domain works right now, so the other names are not even tried.
                Cache::put("subdomains:rest:$domain->id", true, max(60, $trouble->wait));
                $domain->fill(['problem' => $trouble->why, 'said' => $trouble->said] + ($full ? ['checked_at' => now()] : []))->save();
            } catch (Throwable $error) {
                report($error);
            }
            if ($domain->going && ! $domain->names()->exists()) {
                $domain->delete();
            }
        }

        return $count;
    }

    /** @param array{looked: int, compared: int} $count */
    private function runDomain(Domain $domain, bool $full, array &$count, ?float $until): void
    {
        $names = $domain->names()->with(['server.egg', 'server.allocation', 'allocation'])->orderBy('due_at')->orderBy('id')->get()->each(fn (Name $name) => $name->setRelation('domain', $domain));
        $all = null;
        if ($full) {
            $dns = $domain->dns();
            // The key may have lost rights since, or the domain moved.
            $zone = $dns->zone($domain->name);
            $domain->zone = (array) $zone;
            if ($names->isNotEmpty() && ($list = $dns->all($zone)) !== null) {
                $all = [];
                foreach ($list as $rec) {
                    $all[$rec->host][] = $rec;
                }
            }
        }
        foreach ($names as $name) {
            if ($until !== null && microtime(true) > $until) {
                return;
            }
            $count['looked']++;
            $isDue = $name->due_at !== null && $name->due_at->isPast();
            $isNews = $name->done !== null && $name->done !== Wanted::of($name)->sum();
            $isLost = $name->state === 'new' && $name->created_at->lt(now()->subMinutes(3));
            if (! $isDue && ! $isNews && ! $isLost && ! ($full && $name->state !== 'new')) {
                continue;
            }
            $count['compared']++;
            $trouble = $this->trySettle($name, $all);
            if ($trouble?->isWhole()) {
                throw $trouble;
            }
            $domain->problem !== null && $domain->update(['problem' => null, 'said' => null]);
        }
        $full && $domain->fill(['problem' => null, 'said' => null, 'checked_at' => now()]);
        $domain->isDirty() && $domain->save();
    }

    /**
     * Somebody changed this name or asks for another try. The request does not wait for the provider: the queue goes there, and should it
     * not run, the run of every minute does.
     *
     * @param array<string, mixed> $values
     * @param bool|null $claim as in settle()
     */
    public static function soon(Name $name, array $values = [], ?bool $claim = null): void
    {
        $clean = ['problem' => null, 'said' => null, 'tries' => 0, 'due_at' => now()->addMinute()];
        Name::query()->whereKey($name->id)->where('state', '!=', 'going')->update($values + ['state' => 'new'] + $clean);
        Name::query()->whereKey($name->id)->where('state', 'going')->update($clean);
        DB::afterCommit(fn () => SettleName::dispatch($name->id, $claim));
    }

    /**
     * Asked by the scheduler every minute, before anything is started: is there something to do? Something failed and is due again, or the
     * look at everything is due, which finds what nobody told us about. False as well while the tables are not there.
     */
    public static function waits(): bool
    {
        return rescue(fn (): bool => DB::table('subdomains_names')->where('due_at', '<=', now())->exists()
            || DB::table('subdomains_trials')->where('due_at', '<=', now())->exists()
            || (! Cache::has(self::LOOKED) && DB::table('subdomains_domains')->exists()), false, false);
    }

    /** Somebody asked for these names to be looked at now. */
    public static function nudge(callable $which): void
    {
        DB::afterCommit(function () use ($which): void {
            foreach ($which(Name::query())->pluck('id') as $id) {
                SettleName::dispatch($id);
            }
        });
    }
}
