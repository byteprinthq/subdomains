<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Compares one domain with its provider. A domain with very many names is left to the run of every minute, which has more time. */
final class CompareDomain implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 55;

    public string $queue = 'standard';

    public function __construct(private readonly int $domain) {}

    public function handle(Keeper $keeper): void
    {
        $domain = Domain::query()->find($this->domain);
        $domain === null || $keeper->run($domain, true, microtime(true) + 30);
    }
}
