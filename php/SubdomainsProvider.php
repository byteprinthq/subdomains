<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Server\OperationCompleted;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;

final class SubdomainsProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $this->registerPermissions((string) trans('ext-subdomains::rights.about'), [
            'view' => (string) trans('ext-subdomains::rights.view'),
            'create' => (string) trans('ext-subdomains::rights.create'),
            'update' => (string) trans('ext-subdomains::rights.update'),
            'delete' => (string) trans('ext-subdomains::rights.delete'),
        ]);
        $this->registerFields(Egg::class, EggFields::class);
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerCommands([RepairCommand::class]);
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->command('subdomains:repair')->everyMinute()->when(fn () => Keeper::waits())->withoutOverlapping(15)->runInBackground());

        // These only make it quick. The run of every minute would find the same changes by itself.
        $this->listenToServerOperations(function (OperationCompleted $done): void {
            if ($done->operation === 'delete') {
                Keeper::nudge(fn ($names) => $names->whereNull('server_id'));
            } elseif (in_array($done->operation, ['suspend', 'unsuspend', 'transfer'], true)) {
                Keeper::nudge(fn ($names) => $names->whereHas('server', fn ($server) => $server->where('uuid', $done->serverUuid)));
            }
        });
        Server::updated(function (Server $server): void {
            if ($server->wasChanged(['allocation_id', 'node_id', 'egg_id'])) {
                Keeper::nudge(fn ($names) => $names->where('server_id', $server->id));
            }
        });
        // The records at the providers stay, so that players still get to their servers. The owner's page says so and has a button that takes all of them away.
        Event::listen(function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'subdomains') {
                Schema::dropIfExists('subdomains_trials');
                Schema::dropIfExists('subdomains_records');
                Schema::dropIfExists('subdomains_names');
                Schema::dropIfExists('subdomains_domains');
                DB::table('migrations')->where('migration', '2026_12_23_100000_create_subdomains_tables')->delete();
            }
        });
    }
}
