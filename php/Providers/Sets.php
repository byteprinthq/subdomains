<?php

declare(strict_types=1);

namespace Subdomains\Providers;

use Subdomains\Rec;
use Subdomains\Trouble;
use Subdomains\Zone;

/**
 * Providers that keep all records of one kind on one name together as a set, without a number for each. Ours is known by what is in it.
 * When somebody put more into the same set, only our line is changed or taken out.
 */
abstract class Sets extends Provider
{
    /**
     * The sets of one host, or of the whole zone.
     *
     * @return list<array{type: string, host: string, ttl: int, values: list<string>, notes?: list<string>}>
     */
    abstract protected function sets(Zone $zone, ?string $host): array;

    /** @param list<string> $values */
    abstract protected function make(Zone $zone, Rec $rec, array $values): void;

    /** @param list<string> $values */
    abstract protected function put(Zone $zone, Rec $rec, array $values): void;

    abstract protected function drop(Zone $zone, Rec $rec): void;

    final public function at(Zone $zone, string $host): array
    {
        return array_values(array_filter($this->flat($this->sets($zone, $host)), fn (Rec $rec): bool => $rec->host === $host));
    }

    final public function all(Zone $zone): array
    {
        return $this->flat($this->sets($zone, null));
    }

    /** Without numbers, the same words could be somebody else's. Where notes exist, ours has to be on it. */
    final public function isOurs(Rec $there, ?string $mark): bool
    {
        return ! $this->marks() || $there->mark === $mark;
    }

    final public function create(Zone $zone, Rec $rec): string
    {
        $values = $this->values($zone, $rec);
        if (in_array($rec->value(), $values, true)) {
            throw new Trouble('taken');
        }
        $values === [] ? $this->make($zone, $rec, [$rec->value()]) : $this->put($zone, $rec, [...$values, $rec->value()]);

        return self::id($rec);
    }

    final public function update(Zone $zone, string $id, Rec $rec): string
    {
        $old = self::read($id);
        $values = $this->values($zone, $old);
        if (! in_array($old->value(), $values, true)) {
            throw new Trouble('gone');
        }
        $this->put($zone, $rec, array_values(array_unique(array_map(fn (string $value): string => $value === $old->value() ? $rec->value() : $value, $values))));

        return self::id($rec);
    }

    final public function remove(Zone $zone, string $id): void
    {
        $old = self::read($id);
        $values = $this->values($zone, $old);
        $rest = array_values(array_diff($values, [$old->value()]));
        if (count($rest) === count($values)) {
            return;
        }
        $this->maybe(fn () => $rest === [] ? $this->drop($zone, $old) : $this->put($zone, $old, $rest));
    }

    private static function id(Rec $rec): string
    {
        return "$rec->type $rec->host $rec->content";
    }

    private static function read(string $id): Rec
    {
        [$type, $host, $content] = explode(' ', $id, 3);

        return new Rec($type, $host, $content);
    }

    /** @return list<string> */
    private function values(Zone $zone, Rec $rec): array
    {
        foreach ($this->sets($zone, $rec->host) as $set) {
            if ($set['type'] === $rec->type && Rec::name($set['host']) === $rec->host) {
                return array_map(fn (string $value): string => (new Rec($rec->type, $rec->host, $value))->value(), $set['values']);
            }
        }

        return [];
    }

    /** @return list<Rec> */
    private function flat(array $sets): array
    {
        $all = [];
        foreach ($sets as $set) {
            foreach ($set['values'] as $n => $value) {
                $rec = new Rec($set['type'], $set['host'], $value, $set['ttl']);
                $all[] = new Rec($rec->type, $rec->host, $rec->content, $rec->ttl, self::id($rec), ($set['notes'][$n] ?? '') ?: null);
            }
        }

        return $all;
    }
}
