<?php

declare(strict_types=1);

namespace Subdomains;

/** The records a name should have right now. Asks only the database. */
final readonly class Wanted
{
    /** @param list<Rec> $records */
    private function __construct(public array $records, public string $state, public ?string $problem = null) {}

    public static function of(Name $name): self
    {
        $domain = $name->domain;
        $server = $name->server;
        if ($name->state === 'going' || $domain->going || $server === null) {
            return new self([], 'going');
        }
        if ($server->isSuspended() && $domain->rule('suspended')) {
            return new self([], 'off');
        }
        $way = $name->way();
        $to = $way === null ? [] : Address::of($way, $domain);
        $host = $name->host();
        // A name that leads to itself leads nowhere.
        if ($to === [] || $to[0][1] === $host) {
            return new self([], 'problem', 'no_address');
        }
        $ttl = max((int) $domain->rule('ttl'), $domain->area()->least);
        $records = array_map(fn (array $one): Rec => new Rec($one[0], $host, $one[1], $ttl), $to);
        $kind = Kind::of($server);
        // On the usual port the program finds the server without being told.
        if ($kind->service !== null && $way->port !== $kind->port) {
            // An SRV record must not lead to a CNAME, so it takes the host behind it.
            $target = $to[0][0] === 'CNAME' ? $to[0][1] : $host;
            $records[] = new Rec('SRV', "$kind->service.$host", "0 5 $way->port $target", $ttl);
        }

        // The provider holds the records, and nobody asks it: said at the name, so nobody waits for it in vain.
        return new self($records, 'ready', $domain->area()->note === 'elsewhere' ? 'elsewhere' : null);
    }

    public function sum(): string
    {
        // Only this one problem comes and goes with the same records.
        return sha1(json_encode([$this->problem === 'elsewhere' ? $this->problem : $this->state, array_map(fn (Rec $rec): array => [$rec->type, $rec->host, $rec->content, $rec->ttl], $this->records)], JSON_THROW_ON_ERROR));
    }

    /** What people type to join. The port only where they need it. */
    public static function join(Name $name): string
    {
        $way = $name->way();
        $kind = $name->server === null ? Kind::all()['other'] : Kind::of($name->server);

        return $name->host().($way === null || $kind->service !== null || $way->port === $kind->port ? '' : ":$way->port");
    }
}
