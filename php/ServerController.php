<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

final readonly class ServerController
{
    public function __construct(private Keeper $keeper) {}

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $kind = Kind::of($server);
        $used = $this->names($server)->whereNot('state', 'going')->selectRaw('domain_id, count(*) as many')->groupBy('domain_id')->pluck('many', 'domain_id');
        $user = $request->user();
        // Over all domains. Null: the plan sets no number.
        $plan = (int) Allowed::limit($server, 'names', 0);
        $spare = $plan === 0 ? null : max(0, $plan - (int) $used->sum());

        return new JsonResponse([
            'names' => $this->names($server)->with(['domain', 'allocation', 'server.allocation', 'server.egg'])->orderBy('id')->get()->map(fn (Name $name): array => $this->show($name)),
            'domains' => $this->domains($server)->map(fn (Domain $domain): array => [
                'id' => $domain->id, 'name' => $domain->name, 'shown' => Label::shown($domain->name),
                'left' => self::fewer($spare, $domain->rule('limit') === 0 ? null : max(0, $domain->rule('limit') - (int) ($used[$domain->id] ?? 0))),
                'min' => $domain->rule('min'), 'max' => $domain->rule('max'), 'international' => $domain->rule('international'),
            ])->values(),
            // Whether there is an address to lead to.
            'reachable' => $this->domains($server)->contains(fn (Domain $domain): bool => $server->allocation !== null && Address::of($server->allocation, $domain) !== []),
            'kind' => ['id' => $kind->id, 'name' => $kind->name, 'finds_port' => $kind->service !== null, 'port' => $kind->port],
            'allocations' => $user->can('allocation.read', $server) ? $server->allocations()->orderBy('port')->get()->map(fn (Allocation $one): array => ['id' => $one->id, 'address' => "$one->alias:$one->port", 'main' => $one->id === $server->allocation_id]) : [],
            'can' => ['create' => $user->can('ext.subdomains.create', $server), 'update' => $user->can('ext.subdomains.update', $server) && $user->can('allocation.read', $server), 'delete' => $user->can('ext.subdomains.delete', $server)],
        ]);
    }

    /** While somebody types. */
    public function free(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'create');
        $asked = $request->validate(['domain' => 'required|integer', 'name' => 'nullable|string|max:191']);
        $domain = $this->domain($server, (int) $asked['domain']);
        $label = $this->read($domain, (string) ($asked['name'] ?? ''));
        try {
            $free = Cache::remember("subdomains:free:$domain->id:".Kind::of($server)->id.":$label", 30, fn (): bool => $this->keeper->isFree($domain, $this->hosts($server, $domain, $label)));
        } catch (Trouble) {
            // Not known is not a no. The answer comes when the name is made.
            return new JsonResponse(['free' => null, 'host' => "$label.$domain->name"]);
        }
        $free || throw new Refused('taken', status: 409);

        return new JsonResponse(['free' => true, 'host' => "$label.$domain->name"]);
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'create');
        $asked = $request->validate(['domain' => 'required|integer', 'name' => 'required|string|max:191', 'allocation' => 'nullable|integer']);
        $domain = $this->domain($server, (int) $asked['domain']);
        $label = $this->read($domain, $asked['name']);
        $allocation = $this->allocation($request, $server, $asked['allocation'] ?? null);
        if (Address::of($allocation ?? $server->allocation, $domain) === []) {
            throw new Refused('no_address');
        }

        // The typing has asked the provider a moment ago.
        if (Cache::get("subdomains:free:$domain->id:".Kind::of($server)->id.":$label") === false) {
            throw new Refused('taken', status: 409);
        }

        // Counting and writing in one go, or two requests at once would both be the last one allowed.
        $name = Cache::lock("subdomains:server:$server->id", 10)->block(5, function () use ($request, $server, $domain, $label, $allocation): Name {
            // Taken while we waited, perhaps by this very server: that says more than the limit.
            if (Name::query()->where(['domain_id' => $domain->id, 'label' => $label])->exists()) {
                throw new Refused('taken', status: 409);
            }
            $limit = (int) $domain->rule('limit');
            if ($limit > 0 && $this->names($server)->where('domain_id', $domain->id)->whereNot('state', 'going')->count() >= $limit) {
                throw new Refused('limit', ['count' => $limit]);
            }
            $plan = (int) Allowed::limit($server, 'names', 0);
            if ($plan > 0 && $this->names($server)->whereNot('state', 'going')->count() >= $plan) {
                throw new Refused('plan', ['count' => $plan]);
            }
            try {
                return Name::query()->create(['domain_id' => $domain->id, 'label' => $label, 'server_id' => $server->id, 'server_name' => $server->name, 'allocation_id' => $allocation?->id, 'user_id' => $request->user()->id, 'state' => 'new']);
            } catch (UniqueConstraintViolationException) {
                throw new Refused('taken', status: 409);
            }
        });

        // Whether something of somebody else stands there on the domain itself, the queue finds out and the card says it.
        Keeper::soon($name);
        $name = $name->refresh()->load(['domain', 'server.allocation', 'server.egg', 'allocation']);

        Activity::event('server:subdomains.create')->subject($server)->property(['name' => $name->shown(), 'address' => (string) $name->way()?->toString()])->log();

        return new JsonResponse($this->show($name), 201);
    }

    public function update(Request $request, Server $server, int $name): JsonResponse
    {
        $this->may($request, $server, 'update');
        $asked = $request->validate(['allocation' => 'present|nullable|integer']);
        $name = $this->names($server)->with(['domain', 'server.allocation', 'allocation'])->whereNot('state', 'going')->findOrFail($name);
        $allocation = $this->allocation($request, $server, $asked['allocation']);
        if (Address::of($allocation ?? $server->allocation, $name->domain) === []) {
            throw new Refused('no_address');
        }
        if ($allocation?->id === $name->allocation_id) {
            return new JsonResponse($this->show($name));
        }
        $before = (string) $name->way()?->toString();
        Keeper::soon($name, ['allocation_id' => $allocation?->id]);
        $name = $name->refresh()->load(['domain', 'server.allocation', 'server.egg', 'allocation']);
        Activity::event('server:subdomains.update')->subject($server)->property(['name' => $name->shown(), 'old' => $before, 'new' => (string) $name->way()?->toString()])->log();

        return new JsonResponse($this->show($name));
    }

    public function destroy(Request $request, Server $server, int $name): JsonResponse
    {
        $this->may($request, $server, 'delete');
        $name = $this->names($server)->with('domain')->findOrFail($name);
        $shown = $name->shown();
        $name->update(['state' => 'going']);
        Keeper::soon($name);
        Activity::event('server:subdomains.delete')->subject($server)->property('name', $shown)->log();

        return new JsonResponse(['later' => true], 202);
    }

    public function answers(Request $request, Server $server, int $name): JsonResponse
    {
        $this->may($request, $server, 'view');
        $name = $this->names($server)->with('domain')->findOrFail($name);

        return new JsonResponse(['answers' => Cache::remember("subdomains:answers:$name->id:$name->done", 8, fn (): string => Lookup::answers($name))]);
    }

    /** The smaller of two numbers of names that are left; null stands for no limit. */
    private static function fewer(?int $one, ?int $other): ?int
    {
        return $one === null || $other === null ? $one ?? $other : min($one, $other);
    }

    private function may(Request $request, Server $server, string $right): void
    {
        abort_unless($request->user()->can('ext.subdomains.view', $server) && $request->user()->can("ext.subdomains.$right", $server), 403);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Name> */
    private function names(Server $server)
    {
        return Name::query()->where('server_id', $server->id);
    }

    /** @return \Illuminate\Support\Collection<int, Domain> */
    private function domains(Server $server)
    {
        return Domain::query()->orderBy('name')->get()->filter(fn (Domain $domain): bool => $domain->rule('open') && $domain->covers($server));
    }

    private function domain(Server $server, int $id): Domain
    {
        return $this->domains($server)->firstWhere('id', $id) ?? throw new Refused('domain', status: 404);
    }

    private function read(Domain $domain, string $typed): string
    {
        $label = Label::read($typed, $domain);
        $host = "$label.$domain->name";
        // Another of the owner's domains sits there: mc on example.com, when mc.example.com is a domain of its own.
        if (Domain::query()->where('name', $host)->orWhere('name', 'like', '%.'.addcslashes($host, '%_\\'))->exists()) {
            throw new Refused('blocked');
        }
        if (Name::query()->where(['domain_id' => $domain->id, 'label' => $label])->exists()) {
            throw new Refused('taken', status: 409);
        }

        return $label;
    }

    private function allocation(Request $request, Server $server, ?int $id): ?Allocation
    {
        if ($id === null) {
            return null;
        }
        abort_unless($request->user()->can('allocation.read', $server), 403);

        return $server->allocations()->find($id) ?? throw new Refused('allocation');
    }

    /** @return list<string> */
    private function hosts(Server $server, Domain $domain, string $label): array
    {
        $service = Kind::of($server)->service;

        return array_values(array_filter(["$label.$domain->name", $service === null ? null : "$service.$label.$domain->name"]));
    }

    /** @return array<string, mixed> */
    private function show(Name $name): array
    {
        $way = $name->way();

        return [
            'id' => $name->id, 'shown' => $name->shown(), 'host' => $name->host(), 'join' => Wanted::join($name),
            'allocation' => $name->allocation_id, 'address' => $way === null ? null : "$way->alias:$way->port",
            'state' => $name->phase(),
            // What stands behind it at the provider is for the owner. People learn whether waiting helps.
            'problem' => $name->state === 'problem' ? (in_array($name->problem, ['no_address', 'taken'], true) ? $name->problem : 'owner') : null,
        ];
    }
}
