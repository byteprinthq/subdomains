<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Support\Facades\Cache;

/**
 * Asks the name servers of a domain directly. A common resolver would remember "there is no such name" for a while when it is asked a moment
 * too early, and then the person who made the name would be the last one to reach it.
 */
final class Lookup
{
    private const array TYPES = ['A' => 1, 'NS' => 2, 'CNAME' => 5, 'AAAA' => 28, 'SRV' => 33];

    /** @return 'yes'|'not_yet'|'late'|'unknown' late: longer than a provider needs, so waiting alone may not help */
    public static function answers(Name $name): string
    {
        $made = $name->made()->whereNotNull('remote')->get();
        if ($made->isEmpty()) {
            return 'not_yet';
        }
        $servers = self::servers($name->domain->area()->name);
        foreach ($made as $one) {
            $found = null;
            foreach (array_slice($servers, 0, 3) as $server) {
                if (($found = self::ask($server, $one->host, $one->type)) !== null) {
                    break;
                }
            }
            if ($found === null) {
                return 'unknown';
            }
            if (! in_array($one->content, array_map(fn (string $content): string => (new Rec($one->type, $one->host, $content))->content, $found), true)) {
                return $one->updated_at->lt(now()->subMinutes(30)) ? 'late' : 'not_yet';
            }
        }

        return 'yes';
    }

    /** @return list<string> addresses of the name servers */
    private static function servers(string $zone): array
    {
        return Cache::remember("subdomains:ns:$zone", 3600, function () use ($zone): array {
            $all = [];
            foreach (array_slice(@dns_get_record("$zone.", DNS_NS) ?: [], 0, 4) as $one) {
                $all = [...$all, ...array_filter(@gethostbynamel($one['target'].'.') ?: [], Address::isPublic(...))];
            }

            return $all;
        });
    }

    /** @return list<string>|null the contents of the records, or null when the server said nothing useful */
    public static function ask(string $server, string $host, string $type, int $port = 53): ?array
    {
        $socket = @stream_socket_client('udp://'.(str_contains($server, ':') ? "[$server]" : $server).":$port", $code, $said, 2);
        if ($socket === false) {
            return null;
        }
        $id = random_int(0, 0xFFFF);
        stream_set_timeout($socket, 2);
        @fwrite($socket, self::question($id, $host, self::TYPES[$type]));
        $answer = (string) @fread($socket, 4096);
        fclose($socket);

        return self::read($answer, $id, self::TYPES[$type]);
    }

    public static function question(int $id, string $host, int $type): string
    {
        $name = implode('', array_map(fn (string $part): string => chr(strlen($part)).$part, explode('.', $host)))."\0";

        return pack('n6', $id, 0x0100, 1, 0, 0, 0).$name.pack('n2', $type, 1);
    }

    /** @return list<string>|null */
    public static function read(string $answer, int $id, int $type): ?array
    {
        if (strlen($answer) < 12) {
            return null;
        }
        $head = unpack('nid/nflags/nquestions/nanswers', $answer);
        $code = $head['flags'] & 0x0F;
        // 0: here you are. 3: there is no such name. All else is no answer.
        if ($head['id'] !== $id || ($head['flags'] & 0x8000) === 0 || ($code !== 0 && $code !== 3)) {
            return null;
        }
        $at = 12;
        for ($i = 0; $i < $head['questions']; $i++) {
            self::name($answer, $at);
            $at += 4;
        }
        $found = [];
        for ($i = 0; $i < $head['answers'] && $at + 10 < strlen($answer); $i++) {
            self::name($answer, $at);
            if ($at + 10 > strlen($answer)) {
                break;
            }
            $one = unpack('ntype/nclass/Nttl/nlength', $answer, $at);
            $at += 10;
            $data = substr($answer, $at, $one['length']);
            if ($one['type'] === $type && strlen($data) === $one['length']) {
                $inner = $at;
                $found[] = match ($type) {
                    1, 28 => (string) @inet_ntop($data),
                    33 => (function () use ($answer, $data, $at): string {
                        $target = $at + 6;

                        return strlen($data) < 7 ? '' : implode(' ', unpack('n3', $data)).' '.self::name($answer, $target);
                    })(),
                    default => self::name($answer, $inner),
                };
            }
            $at += $one['length'];
        }

        return $found;
    }

    /** Reads a name and moves on behind it. Names may point back to earlier ones. */
    private static function name(string $answer, int &$at): string
    {
        $parts = [];
        $read = $at;
        $jumped = false;
        for ($steps = 0; $steps < 128; $steps++) {
            $length = ord($answer[$read] ?? "\0");
            if (($length & 0xC0) === 0xC0) {
                $jumped || $at = $read + 2;
                $jumped = true;
                $read = (($length & 0x3F) << 8) | ord($answer[$read + 1] ?? "\0");

                continue;
            }
            $read++;
            if ($length === 0) {
                break;
            }
            $parts[] = substr($answer, $read, $length);
            $read += $length;
        }
        $jumped || $at = $read;

        return implode('.', $parts);
    }
}
