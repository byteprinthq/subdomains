<?php

// The command of every minute is only started when there is something to do. Needs the installed extension; everything is rolled back.
declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Subdomains\Keeper;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['cache.default' => 'array']);
// The panel fills the schedule when its console starts.
$app->make(Kernel::class)->call('schedule:list');

$asked = $wrong = 0;
$event = array_values(array_filter($app->make(Schedule::class)->events(), fn ($one): bool => str_contains((string) $one->command, 'subdomains:repair')))[0];
$is = function (string $what, bool $want) use (&$asked, &$wrong, $event, $app): void {
    $asked++;
    if ($want !== $event->filtersPass($app)) {
        $wrong++;
        echo "WRONG $what\n";
    }
};

DB::beginTransaction();
try {
    DB::table('subdomains_domains')->delete();
    DB::table('subdomains_trials')->delete();
    $is('nothing there', false);
    $domain = DB::table('subdomains_domains')->insertGetId(['name' => 'when.example', 'provider' => 'powerdns', 'keys' => '', 'zone' => '{}', 'rules' => '{}']);
    $is('a domain that was not looked at', true);
    Cache::put(Keeper::LOOKED, true, 290);
    $is('just looked at', false);
    $name = DB::table('subdomains_names')->insertGetId(['domain_id' => $domain, 'label' => 'x', 'server_name' => 'x', 'due_at' => now()->addHour()]);
    $is('waits for later', false);
    DB::table('subdomains_names')->where('id', $name)->update(['due_at' => now()->subSecond()]);
    $is('due again', true);
} finally {
    DB::rollBack();
}
echo "$asked questions, ", $wrong ? "$wrong wrong" : 'all right', "\n";
exit($wrong ? 1 : 0);
