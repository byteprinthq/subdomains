<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class RepairCommand extends Command
{
    protected $signature = 'subdomains:repair {--all : Compare every record with the provider, not only what is due}';

    protected $description = 'Bring the DNS records of the servers in order.';

    public function handle(Keeper $keeper): int
    {
        Trial::sweep();
        $count = $keeper->run(compare: (bool) $this->option('all'));
        // Only after it: a run that was cut short is started again in the next minute.
        Cache::put(Keeper::LOOKED, true, 290);
        $this->info("{$count['looked']} names looked at, {$count['compared']} compared with their provider.");
        foreach (Domain::query()->whereNotNull('problem')->get() as $domain) {
            $this->warn("$domain->name: $domain->problem $domain->said");
        }

        return self::SUCCESS;
    }
}
