<?php

declare(strict_types=1);

namespace Subdomains;

use RuntimeException;

/**
 * What a DNS provider did not let us do. `why` is one of: key, rights, zone, gone, busy, away, taken, unsure, full, refused, no_address, plain, locked.
 * `made`: what the provider calls a record that it did make before something else went wrong.
 * `said` holds the provider's own words, for administrators only.
 */
final class Trouble extends RuntimeException
{
    public function __construct(public readonly string $why, public readonly string $said = '', public readonly int $wait = 0, public readonly ?string $made = null)
    {
        parent::__construct(trim("$why $said"));
    }

    /** Nothing else on this domain would work right now either. */
    public function isWhole(): bool
    {
        return in_array($this->why, ['key', 'rights', 'zone', 'busy', 'away', 'plain'], true);
    }
}
