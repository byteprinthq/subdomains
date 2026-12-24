<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** The record of a test, once more. When this never runs, the run of every minute does it. */
final class ClearTrial implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 55;

    public string $queue = 'standard';

    public function __construct(private readonly int $trial) {}

    public function handle(): void
    {
        Trial::query()->find($this->trial)?->tryClear();
    }
}
