<?php

declare(strict_types=1);

namespace Subdomains;

/**
 * One DNS record in a single way of writing, whatever the provider writes: names in small letters and without the dot at the end,
 * SRV as "priority weight port target".
 */
final readonly class Rec
{
    public string $host;

    public string $content;

    public function __construct(public string $type, string $host, string $content, public int $ttl = 0, public ?string $id = null, public ?string $mark = null)
    {
        $this->host = self::name($host);
        $this->content = match ($type) {
            'AAAA' => (string) (($raw = @inet_pton($content)) ? inet_ntop($raw) : $content),
            'CNAME' => self::name($content),
            'SRV' => self::name((string) preg_replace('/\s+/', ' ', trim($content))),
            default => trim($content),
        };
    }

    public function marked(?string $mark): self
    {
        return new self($this->type, $this->host, $this->content, $this->ttl, $this->id, $mark);
    }

    public static function name(string $name): string
    {
        return strtolower(rtrim(trim($name), '.'));
    }

    public function same(string $type, string $host, string $content): bool
    {
        return $this->type === $type && $this->host === $host && $this->content === $content;
    }

    /** @return array{int, int, int, string} priority, weight, port, target */
    public function srv(): array
    {
        [$priority, $weight, $port, $target] = explode(' ', $this->content, 4) + ['0', '0', '0', ''];

        return [(int) $priority, (int) $weight, (int) $port, $target];
    }

    /** The host as its zone writes it: "www", or "" for the domain itself. */
    public function within(string $zone): string
    {
        return self::cut($this->host, $zone);
    }

    public static function cut(string $host, string $zone): string
    {
        return $host === $zone ? '' : substr($host, 0, -strlen($zone) - 1);
    }

    /** As zone files write it: names end with a dot. */
    public function value(): string
    {
        return $this->type === 'CNAME' || $this->type === 'SRV' ? "$this->content." : $this->content;
    }
}
