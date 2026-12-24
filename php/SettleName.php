<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One name, soon after something changed. When it does not work, the run of every minute goes on with it. */
final class SettleName implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 55;

    public string $queue = 'standard';

    public function __construct(private readonly int $name, private readonly ?bool $claim = null) {}

    public function handle(Keeper $keeper): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        $name = Name::query()->find($this->name);
        // Somebody else may be at it, with what was wanted a moment ago.
        for ($n = 0; $name !== null && $n < 15; $n++) {
            try {
                if ($keeper->settle($name, null, $this->claim)) {
                    return;
                }
            } catch (Trouble) {
                // It is written down at the name.
                return;
            }
            sleep(1);
        }
    }
}
