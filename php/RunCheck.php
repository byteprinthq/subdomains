<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Tries a key while the dialog asks for the result. The key waits in the queue encrypted. */
final class RunCheck implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 55;

    public string $queue = 'standard';

    /** @param array<string, string> $keys */
    public function __construct(private readonly string $id, private readonly string $provider, private readonly string $name, private readonly array $keys, private readonly string $passed) {}

    public function handle(): void
    {
        $check = Check::run($this->provider, $this->keys, $this->name);
        if ($check['zone'] !== null && ! in_array(false, array_column($check['steps'], 'ok'), true)) {
            Cache::put($this->passed, (array) $check['zone'], 900);
        }
        $this->say(['steps' => $check['steps'], 'zone' => $check['zone']?->name, 'left' => $check['left'], 'note' => $check['zone']?->note, 'least' => $check['zone']?->least]);
    }

    public function failed(?Throwable $error): void
    {
        $this->say(['steps' => [['id' => 'find', 'ok' => false, 'problem' => 'away', 'said' => null]], 'zone' => null, 'left' => null, 'note' => null, 'least' => null]);
    }

    /** @param array<string, mixed> $result */
    private function say(array $result): void
    {
        Cache::put("subdomains:test:$this->id", $result, 300);
    }
}
