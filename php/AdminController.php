<?php

declare(strict_types=1);

namespace Subdomains;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Subdomains\Providers\PowerDns;
use Subdomains\Providers\Provider;

/** The owner's page. The panel lets administrators through only. */
final readonly class AdminController
{
    public function index(): JsonResponse
    {
        $lacking = Allocation::query()->whereNotNull('server_id')->distinct()->get(['node_id', 'ip', 'ip_alias'])
            ->filter(fn (Allocation $one): bool => Address::read($one->ip_alias ?? '') === [] && Address::read($one->ip) === [])->pluck('node_id')->unique();

        return new JsonResponse([
            'away' => $this->away(),
            'domains' => Domain::query()->withCount(['names', 'names as troubled_count' => Name::troubled(...)])->orderBy('name')->get()->map($this->describe(...)),
            'providers' => array_map(fn (string $id): array => ['id' => $id, 'name' => Provider::ALL[$id]::NAME, 'fields' => array_map(fn (string $key): array => ['id' => $key, 'secret' => Provider::ALL[$id]::FIELDS[$key]], array_keys(Provider::ALL[$id]::FIELDS))], array_keys(Provider::ALL)),
            'eggs' => Egg::query()->orderBy('name')->get()->map(fn (Egg $egg): array => ['id' => $egg->id, 'name' => $egg->name, 'finds_port' => Kind::ofEgg($egg)->service !== null]),
            // Nodes where servers have only addresses nobody outside can reach.
            'nodes' => Node::query()->orderBy('name')->get(['id', 'name'])->map(fn (Node $node): array => ['id' => $node->id, 'name' => $node->name, 'lacks_address' => $lacking->contains($node->id)]),
            'ready' => Label::READY,
            // Records of tests that may still be at a provider.
            'trials' => Trial::query()->whereNotNull('problem')->orderBy('id')->get()->map(fn (Trial $one): array => ['id' => $one->id, 'host' => $one->host, 'provider' => Provider::ALL[$one->provider]::NAME, 'problem' => $one->problem, 'said' => $one->said]),
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        [$provider, $name, $keys] = $this->access($request);
        $id = Str::random(40);
        Cache::put("subdomains:test:$id", [], 300);
        RunCheck::dispatch($id, $provider, $name, $keys, $this->passed($provider, $name, $keys));

        return new JsonResponse(['id' => $id], 202);
    }

    /** What a test has found, or that it goes on. */
    public function tested(string $id): JsonResponse
    {
        $result = Cache::get("subdomains:test:$id") ?? abort(404);

        return new JsonResponse($result === [] ? ['steps' => null] : $result);
    }

    public function store(Request $request): JsonResponse
    {
        [$provider, $name, $keys] = $this->access($request);
        if (Domain::query()->where('name', $name)->exists()) {
            throw new Refused('domain_exists');
        }
        $zone = Cache::pull($this->passed($provider, $name, $keys)) ?? throw new Refused('untested');
        try {
            $domain = Domain::query()->create(['name' => $name, 'provider' => $provider, 'keys' => $keys, 'zone' => $zone, 'rules' => ['ttl' => max(300, $zone['least'])] + Domain::RULES, 'checked_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            // Another administrator was a moment faster.
            throw new Refused('domain_exists');
        }
        Activity::event('admin:subdomains.domain-create')->property(['domain' => $domain->name, 'provider' => Provider::ALL[$provider]::NAME])->log();

        return new JsonResponse($this->describe($domain), 201);
    }

    public function update(Request $request, int $domain): JsonResponse
    {
        $domain = Domain::query()->where('going', false)->findOrFail($domain);
        if ($request->has('provider')) {
            [$provider, $name, $keys] = $this->access($request, $domain);
            $zone = Cache::pull($this->passed($provider, $name, $keys)) ?? throw new Refused('untested');
            // The numbers of our records belong to the provider that gave them.
            if (($provider !== $domain->provider || $zone['id'] !== $domain->zone['id']) && $domain->names()->exists()) {
                throw new Refused('domain_in_use');
            }
            $domain->fill(['provider' => $provider, 'keys' => $keys, 'zone' => $zone, 'problem' => null, 'said' => null, 'checked_at' => null]);
            Cache::forget("subdomains:rest:$domain->id");
            $domain->names()->whereNotNull('problem')->update(['due_at' => now(), 'tries' => 0]);
        }
        if ($request->has('rules')) {
            $domain->rules = $this->rules($request, $domain);
        }
        $changed = array_values(array_intersect(array_keys($domain->getDirty()), ['provider', 'keys', 'rules']));
        $domain->save();
        if ($changed !== []) {
            // Which part was changed, never what it holds: one of them is a key.
            Activity::event('admin:subdomains.domain-update')->property(['domain' => $domain->name, 'changed' => implode(', ', $changed)])->log();
        }

        return new JsonResponse($this->describe($domain->loadCount('names')));
    }

    public function destroy(Request $request, int $domain): JsonResponse
    {
        $domain = Domain::query()->withCount('names')->findOrFail($domain);
        $leave = $request->boolean('leave');
        Activity::event('admin:subdomains.domain-delete')->property(['domain' => $domain->name, 'count' => $domain->names_count])->log();
        if ($leave || $domain->names_count === 0) {
            $domain->delete();

            return new JsonResponse(['later' => false]);
        }
        $domain->update(['going' => true]);
        $domain->names()->update(['state' => 'going', 'due_at' => now(), 'tries' => 0]);
        Cache::forget("subdomains:rest:$domain->id");
        Keeper::nudge(fn ($names) => $names->where('domain_id', $domain->id));

        return new JsonResponse(['later' => true]);
    }

    /** Every record we made goes, everywhere. For an owner who is about to remove the extension. */
    public function takeAway(): JsonResponse
    {
        $count = $this->away();
        foreach (Domain::query()->get() as $domain) {
            // No new names while the others go. The owner can allow them again in the settings.
            $domain->update(['rules' => ['open' => false] + $domain->rules]);
            Cache::forget("subdomains:rest:$domain->id");
        }
        Name::query()->update(['state' => 'going', 'problem' => null, 'said' => null, 'due_at' => now(), 'tries' => 0]);
        Trial::query()->update(['due_at' => now(), 'tries' => 0]);
        Activity::event('admin:subdomains.take-away')->property(['count' => $count['records'], 'names' => $count['names']])->log();
        TakeAway::dispatch();

        return new JsonResponse($this->away(), 202);
    }

    /** @return array{records: int, names: int, going: int, stuck: list<array{domain: string, problem: string, said: string|null, names: int}>} */
    private function away(): array
    {
        $stuck = Name::query()->where('state', 'going')->whereNotNull('problem')->with('domain')->get()->groupBy(fn (Name $name): string => "$name->domain_id $name->problem");

        return [
            'records' => Made::query()->count() + Trial::query()->count(), 'names' => Name::query()->count(), 'going' => Name::query()->where('state', 'going')->count(),
            'stuck' => $stuck->map(fn ($names): array => ['domain' => Label::shown($names[0]->domain->name), 'problem' => $names[0]->problem, 'said' => $names[0]->said, 'names' => $names->count()])->values()->all(),
        ];
    }

    /** Compares everything on this domain with the provider, now. */
    public function compare(int $domain): JsonResponse
    {
        $domain = Domain::query()->findOrFail($domain);
        // Not compared: should the queue not run, or have too little time, the run of every minute does it.
        $domain->update(['checked_at' => null]);
        Cache::forget("subdomains:rest:$domain->id");
        CompareDomain::dispatch($domain->id);

        return new JsonResponse(['comparing' => true], 202);
    }

    public function names(Request $request): JsonResponse
    {
        $asked = $request->validate(['search' => 'nullable|string|max:191', 'domain' => 'nullable|integer', 'troubled' => 'nullable|boolean', 'page' => 'nullable|integer|min:1|max:100000']);
        $search = mb_strtolower(trim($asked['search'] ?? ''));
        $page = Name::query()->with(['domain', 'user:id,username,uuid', 'server.allocation', 'server.egg', 'allocation'])
            ->when($asked['domain'] ?? null, fn ($names, $id) => $names->where('domain_id', $id))
            ->when($request->boolean('troubled'), Name::troubled(...))
            ->when($search !== '', function ($names) use ($search): void {
                $like = fn (string $text): string => '%'.addcslashes($text, '%_\\').'%';
                // "survival.example.com" finds it as well as "surv".
                $label = explode('.', $search)[0];
                $rest = str_contains($search, '.') ? substr($search, strlen($label) + 1) : '';
                $code = $label === '' ? '' : (idn_to_ascii($label) ?: $label);
                $names->where(fn ($either) => $either
                    ->where(fn ($both) => $both->where('label', 'like', $like($code))->when($rest !== '', fn ($more) => $more->whereHas('domain', fn ($domain) => $domain->where('name', 'like', addcslashes($rest, '%_\\').'%'))))
                    ->orWhere('server_name', 'like', $like($search))
                    ->orWhereHas('user', fn ($user) => $user->where('username', 'like', $like($search))));
            })
            ->orderByDesc('id')->paginate(25, ['*'], 'page', (int) ($asked['page'] ?? 1));

        return new JsonResponse(['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'names' => array_map(fn (Name $name): array => [
            'id' => $name->id, 'shown' => $name->shown(), 'host' => $name->host(), 'state' => $name->phase(), 'problem' => $name->problem, 'said' => $name->said, 'due' => $name->due_at?->toIso8601String(),
            'server' => $name->server_name, 'server_id' => $name->server_id, 'user' => $name->user?->username, 'user_id' => $name->user?->id,
            'address' => ($way = $name->way()) === null ? null : "$way->alias:$way->port", 'made' => $name->created_at?->toIso8601String(),
        ], $page->items())]);
    }

    public function again(int $name): JsonResponse
    {
        Keeper::soon(Name::query()->findOrFail($name));

        return new JsonResponse(['later' => true], 202);
    }

    /** The owner says whose a record is that nobody else can tell the maker of. */
    public function claim(Request $request, int $name): JsonResponse
    {
        $ours = (bool) $request->validate(['ours' => 'required|boolean'])['ours'];
        Keeper::soon(Name::query()->where('problem', 'unsure')->findOrFail($name), claim: $ours);

        return new JsonResponse(['later' => true], 202);
    }

    public function clearTrial(int $trial): JsonResponse
    {
        $trial = Trial::query()->findOrFail($trial);
        $trial->update(['problem' => 'trying', 'said' => null, 'due_at' => now()->addMinute()]);
        ClearTrial::dispatch($trial->id);

        return new JsonResponse(['later' => true], 202);
    }

    /** The owner removed the record at the provider. */
    public function forgetTrial(int $trial): JsonResponse
    {
        Trial::query()->findOrFail($trial)->delete();

        return new JsonResponse(['problem' => null]);
    }

    public function removeName(Request $request, int $name): JsonResponse
    {
        $name = Name::query()->with(['domain', 'server'])->findOrFail($name);
        $shown = $name->shown();
        $server = $name->server;
        if ($request->boolean('leave')) {
            $name->delete();
        } else {
            $name->update(['state' => 'going']);
            Keeper::soon($name);
        }
        // Without a server there is no log of a server to write to.
        $server === null
            ? Activity::event('admin:subdomains.name-delete')->property('name', $shown)->log()
            : Activity::event('server:subdomains.delete')->subject($server)->property('name', $shown)->log();

        return new JsonResponse(['later' => Name::query()->whereKey($name->id)->exists()]);
    }

    /** @return array{string, string, array<string, string>} provider, domain, keys */
    private function access(Request $request, ?Domain $domain = null): array
    {
        $asked = $request->validate(['provider' => ['required', Rule::in(array_keys(Provider::ALL))], 'name' => 'required|string|max:191', 'keys' => 'present|array', 'keys.*' => 'nullable|string|max:500', 'domain' => 'nullable|integer']);
        $domain ??= isset($asked['domain']) ? Domain::query()->find($asked['domain']) : null;
        $name = Rec::name(preg_replace('#^https?://|/.*$#i', '', trim($asked['name'])) ?? '');
        $name = preg_match('/[^\x00-\x7f]/', $name) ? (string) idn_to_ascii($name) : $name;
        if (! Address::isHost($name) || ($domain !== null && $domain->name !== $name)) {
            throw new Refused('domain_name');
        }
        $keys = [];
        foreach (array_keys(Provider::ALL[$asked['provider']]::FIELDS) as $field) {
            // Left empty while changing: the one that is stored stays.
            $keys[$field] = trim((string) ($asked['keys'][$field] ?? '')) ?: ($domain?->provider === $asked['provider'] ? $domain->keys[$field] ?? '' : '');
            // A line break in here would write headers of its own.
            if ($keys[$field] === '' || preg_match('/[^\x21-\x7e]/', $keys[$field])) {
                throw new Refused('key_empty');
            }
        }

        if ($asked['provider'] === 'powerdns') {
            $keys['plain'] = ($asked['keys']['plain'] ?? '') === '1' ? '1' : '';
            $refusal = PowerDns::refusal($keys);
            $refusal === null || throw new Refused($refusal);
        }

        return [$asked['provider'], $name, $keys];
    }

    private function passed(string $provider, string $name, array $keys): string
    {
        return 'subdomains:passed:'.hash_hmac('sha256', json_encode([$provider, $name, $keys], JSON_THROW_ON_ERROR), config()->string('app.key'));
    }

    /** @return array<string, mixed> */
    private function rules(Request $request, Domain $domain): array
    {
        $say = fn (string $reason): string => (string) trans("ext-subdomains::ui.why.$reason");
        $rules = $request->validate([
            'rules.open' => 'required|boolean', 'rules.limit' => 'required|integer|between:0,100', 'rules.min' => 'required|integer|between:1,63', 'rules.max' => 'required|integer|between:1,63|gte:rules.min',
            'rules.international' => 'required|boolean', 'rules.ready' => 'required|boolean', 'rules.suspended' => 'required|boolean',
            'rules.pattern' => ['present', 'nullable', 'string', 'max:200', function (string $field, mixed $value, Closure $fail) use ($say): void {
                is_string($value) && $value !== '' && @preg_match(Label::pattern($value), '') === false && $fail($say('bad_pattern'));
            }],
            'rules.blocked' => 'present|array|max:1000', 'rules.blocked.*' => ['string', 'max:63'],
            'rules.ttl' => ['required', 'integer', 'min:'.max(60, $domain->area()->least), 'max:86400'],
            'rules.eggs' => 'present|array', 'rules.eggs.*' => 'integer|exists:eggs,id', 'rules.nodes' => 'present|array', 'rules.nodes.*' => 'integer|exists:nodes,id',
            'rules.targets' => 'present|array', 'rules.targets.*' => ['nullable', 'string', 'max:300', function (string $field, mixed $value, Closure $fail) use ($say): void {
                is_string($value) && trim($value) !== '' && Address::read($value) === [] && $fail($say('bad_target'));
            }],
        ], [], array_map(fn (string $word): string => (string) trans("ext-subdomains::ui.admin.$word"), ['rules.min' => 'min', 'rules.max' => 'max', 'rules.limit' => 'limit', 'rules.ttl' => 'ttl', 'rules.pattern' => 'pattern', 'rules.blocked' => 'blocked', 'rules.blocked.*' => 'blocked']))['rules'];
        $rules['pattern'] = (string) $rules['pattern'];
        $rules['blocked'] = array_values(array_unique(array_filter(array_map(fn (string $word): string => mb_strtolower(trim($word)), $rules['blocked']))));
        $rules['targets'] = array_filter(array_map(fn (?string $target): string => trim((string) $target), $rules['targets']));
        foreach (['eggs', 'nodes'] as $list) {
            $rules[$list] = array_values(array_map(intval(...), $rules[$list]));
        }
        foreach (['limit', 'min', 'max', 'ttl'] as $number) {
            $rules[$number] = (int) $rules[$number];
        }

        return array_intersect_key($rules, Domain::RULES);
    }

    /** @return array<string, mixed> */
    private function describe(Domain $domain): array
    {
        return [
            'id' => $domain->id, 'name' => $domain->name, 'shown' => Label::shown($domain->name), 'provider' => $domain->provider, 'zone' => $domain->zone['name'], 'note' => $domain->zone['note'] ?? null, 'least' => $domain->zone['least'],
            'keys' => array_filter($domain->keys, fn (string $field): bool => ! (Provider::ALL[$domain->provider]::FIELDS[$field] ?? false), ARRAY_FILTER_USE_KEY) ?: (object) [],
            'rules' => ['targets' => (object) $domain->rule('targets')] + $domain->rules + Domain::RULES,
            'problem' => $domain->problem, 'said' => $domain->said, 'going' => $domain->going, 'comparing' => $domain->checked_at === null, 'checked' => $domain->checked_at?->toIso8601String(),
            'names' => (int) ($domain->names_count ?? 0), 'troubled' => (int) ($domain->troubled_count ?? 0),
        ];
    }
}
