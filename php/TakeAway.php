<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Starts taking every record away. What it does not reach in its time, or what fails, the run of every minute goes on with. */
final class TakeAway implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 55;

    public string $queue = 'standard';

    public function handle(Keeper $keeper): void
    {
        $until = microtime(true) + 30;
        Trial::sweep();
        $keeper->run(until: $until);
    }
}
