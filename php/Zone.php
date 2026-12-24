<?php

declare(strict_types=1);

namespace Subdomains;

/** A domain as the provider knows it. Our names may sit deeper: play.example.com inside the zone example.com. */
final readonly class Zone
{
    /** @param string|null $note 'pending': the provider does not answer for this domain yet, 'locked': it takes no changes, 'elsewhere': its name servers are not the provider's */
    public function __construct(public string $id, public string $name, public int $least = 60, public ?string $note = null) {}
}
