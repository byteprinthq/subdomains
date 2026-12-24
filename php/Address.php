<?php

declare(strict_types=1);

namespace Subdomains;

use Pterodactyl\Models\Allocation;

/** Where a name has to lead so that people outside get to a server. */
final class Address
{
    /**
     * The alias of the allocation, else its address, else what the owner wrote for the node.
     *
     * @return list<array{string, string}> type and content of the records; empty: nobody outside can get there
     */
    public static function of(?Allocation $allocation, Domain $domain): array
    {
        return $allocation === null ? [] : (self::read($allocation->ip_alias ?? '') ?: self::read($allocation->ip) ?: self::read((string) ($domain->rule('targets')[$allocation->node_id] ?? '')));
    }

    /**
     * One host name, or addresses with commas between them.
     *
     * @return list<array{string, string}>
     */
    public static function read(string $text): array
    {
        $found = [];
        foreach (array_filter(array_map(trim(...), explode(',', $text))) as $one) {
            $one = trim($one, '[]');
            if (filter_var($one, FILTER_VALIDATE_IP)) {
                if (self::isPublic($one)) {
                    $found[] = [str_contains($one, ':') ? 'AAAA' : 'A', $one];
                }
            } elseif (self::isHost($one)) {
                return [['CNAME', Rec::name($one)]];
            }
        }

        return array_values(array_unique($found, SORT_REGULAR));
    }

    public static function isHost(string $name): bool
    {
        $name = Rec::name($name);

        // An alias can be any text. "Main address" is no host, and neither is "localhost" or "node.local".
        return strlen($name) <= 253 && preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])$/', $name) === 1 && ! preg_match('/\.(local|localhost|internal|lan|home|arpa)$/', $name);
    }

    public static function isPublic(string $address): bool
    {
        // 100.64.0.0/10 belongs to providers and private meshes; PHP counts it as public.
        if (str_starts_with($address, '100.') && ($second = (int) explode('.', $address)[1]) >= 64 && $second < 128) {
            return false;
        }

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
