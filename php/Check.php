<?php

declare(strict_types=1);

namespace Subdomains;

use Subdomains\Providers\Provider;
use Throwable;

/** Tries a key for real: finds the domain, reads, makes one record and takes it away again. */
final class Check
{
    /**
     * @param array<string, string> $keys
     * @return array{steps: list<array{id: string, ok: bool, problem: string|null, said: string|null}>, zone: Zone|null, left: string|null} left: the host of a record that may still be there
     */
    public static function run(string $provider, array $keys, string $domain): array
    {
        /** @var Provider $dns */
        $dns = new (Provider::ALL[$provider])($keys);
        $zone = null;
        /** @var Trial|null $trial */
        $trial = null;
        $steps = [];
        foreach ([
            'find' => function () use ($dns, $domain, &$zone): void {
                $zone = $dns->zone($domain);
                if ($zone->note === 'locked') {
                    throw new Trouble('locked');
                }
            },
            'read' => function () use ($dns, $domain, &$zone): void {
                $dns->at($zone, "byteprint-test.$domain");
            },
            'write' => function () use ($dns, $provider, $keys, $domain, &$zone, &$trial): void {
                $trial = Trial::start($provider, $keys, $zone, $domain);
                $dns->create($zone, new Rec('A', $trial->host, Trial::ADDRESS, max(300, $zone->least), mark: 'Byteprint Subdomains, test'));
            },
            'remove' => function () use ($dns, &$trial): void {
                $trial->clear($dns);
            },
        ] as $step => $try) {
            try {
                try {
                    $try();
                } catch (Trouble $trouble) {
                    throw $trouble;
                } catch (Throwable $error) {
                    // An answer nobody expected. What was asked for may have happened.
                    report($error);
                    throw new Trouble('away');
                }
                $steps[] = ['id' => $step, 'ok' => true, 'problem' => null, 'said' => null];
            } catch (Trouble $trouble) {
                $steps[] = ['id' => $step, 'ok' => false, 'problem' => $trouble->why === 'gone' ? 'zone' : $trouble->why, 'said' => $trouble->said ?: null];
                if ($step === 'remove' || ($step === 'write' && $trouble->why === 'away')) {
                    $trial?->put($trouble);
                } else {
                    // A clear no: nothing was made.
                    $trial?->delete();
                    $trial = null;
                }

                return ['steps' => $steps, 'zone' => $zone, 'left' => $trial?->host];
            }
        }
        $trial?->delete();

        return ['steps' => $steps, 'zone' => $zone, 'left' => null];
    }
}
