<?php

declare(strict_types=1);

namespace Subdomains;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;

/**
 * How people reach a kind of server. With `service` the program people play with asks DNS for the port (an SRV record), so nobody types it.
 * Only programs are listed with one whose makers say so or whose code does it:
 * - TeamSpeak: https://support.teamspeak.com/hc/en-us/articles/360002711418
 * - Mumble: src/ServerResolver.cpp of mumble-voip/mumble
 * - FiveM and RedM: code/components/net-base/src/NetAddress.cpp of citizenfx/fivem
 * - Factorio: changes of 1.1.67; Vintage Story: its wiki, "Setting up a Multiplayer Server"
 */
final readonly class Kind
{
    private function __construct(public string $id, public string $name, public ?string $service, public ?int $port) {}

    /** @return array<string, self> */
    public static function all(): array
    {
        static $all;

        return $all ??= array_column(array_map(fn (array $one): self => new self(...$one), [
            ['minecraft', 'Minecraft Java', '_minecraft._tcp', 25565],
            ['bedrock', 'Minecraft Bedrock', null, 19132],
            ['teamspeak', 'TeamSpeak 3', '_ts3._udp', 9987],
            ['mumble', 'Mumble', '_mumble._tcp', 64738],
            ['fivem', 'FiveM, RedM', '_cfx._udp', 30120],
            ['factorio', 'Factorio', '_factorio._udp', 34197],
            ['vintagestory', 'Vintage Story', '_vintagestory._tcp', 42420],
            ['rust', 'Rust', null, 28015],
            ['other', '', null, null],
        ]), null, 'id');
    }

    public static function of(Server $server): self
    {
        return self::ofEgg($server->egg, $server->startup ?? '');
    }

    public static function ofEgg(?Egg $egg, string $startup = ''): self
    {
        $all = self::all();
        if ($egg === null) {
            return $all['other'];
        }
        $chosen = Extensions::settings('subdomains')->fields($egg)->get('kind');

        return $all[is_string($chosen) ? $chosen : ''] ?? $all[self::guess($egg->name, (array) $egg->features, $startup ?: (string) $egg->startup)];
    }

    /** @param array<string> $features */
    public static function guess(string $name, array $features, string $startup): string
    {
        return match (true) {
            (bool) preg_match('/bedrock|nukkit|pocket\s?mine/i', $name) => 'bedrock',
            (bool) preg_match('/team\s?speak|\bts3\b/i', $name) => 'teamspeak',
            (bool) preg_match('/mumble|murmur/i', $name) => 'mumble',
            (bool) preg_match('/fivem|redm|cfx/i', $name) => 'fivem',
            (bool) preg_match('/factorio/i', $name) => 'factorio',
            (bool) preg_match('/vintage\s?story/i', $name) => 'vintagestory',
            (bool) preg_match('/\brust\b/i', $name) => 'rust',
            in_array('eula', $features, true), (bool) preg_match('/minecraft|\b(paper|purpur|spigot|bukkit|folia|fabric|quilt|(neo)?forge|sponge|velocity|bungeecord|waterfall)\b/i', $name) => 'minecraft',
            default => 'other',
        };
    }
}
