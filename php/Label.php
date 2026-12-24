<?php

declare(strict_types=1);

namespace Subdomains;

use Spoofchecker;

/** What a person types before the domain, and whether it may be used. */
final class Label
{
    /** Names that look official or that other things on a domain need. */
    public const array READY = [
        'www', 'web', 'mail', 'email', 'smtp', 'imap', 'pop', 'pop3', 'mx', 'webmail', 'autodiscover', 'autoconfig', 'postmaster', 'hostmaster', 'webmaster', 'abuse', 'noreply',
        'admin', 'administrator', 'root', 'panel', 'control', 'cpanel', 'plesk', 'whm', 'dashboard', 'manage', 'client', 'clients', 'portal', 'login', 'signin', 'signup', 'register', 'auth', 'sso', 'account', 'accounts',
        'api', 'app', 'apps', 'cdn', 'static', 'assets', 'media', 'img', 'images', 'files', 'download', 'downloads', 'upload', 'ftp', 'sftp', 'ssh', 'vpn', 'proxy', 'git', 'db', 'database', 'mysql', 'phpmyadmin', 'redis', 'backup', 'backups',
        'ns', 'dns', 'node', 'nodes', 'wings', 'daemon', 'host', 'hosting', 'localhost', 'server', 'status', 'monitor', 'metrics',
        'support', 'help', 'helpdesk', 'ticket', 'tickets', 'contact', 'billing', 'invoice', 'pay', 'payment', 'payments', 'shop', 'store', 'legal', 'security', 'verify', 'official', 'staff', 'team', 'moderator', 'owner',
        'blog', 'news', 'docs', 'wiki', 'forum', 'forums', 'community', 'dev', 'test', 'testing', 'staging', 'beta', 'demo', 'internal', 'intranet', 'corp',
    ];

    /** Checks what was typed against the rules of the domain and returns it as DNS writes it. */
    public static function read(string $typed, Domain $domain): string
    {
        $typed = mb_strtolower(trim($typed));
        if ($typed === '') {
            throw new Refused('empty');
        }
        if (str_contains($typed, '.')) {
            throw new Refused('dot');
        }
        if (str_starts_with($typed, 'xn--') || substr($typed, 2, 2) === '--') {
            throw new Refused('coded');
        }
        $length = mb_strlen($typed);
        if ($length < $domain->rule('min')) {
            throw new Refused('short', ['count' => (int) $domain->rule('min')]);
        }
        if ($length > $domain->rule('max')) {
            throw new Refused('long', ['count' => (int) $domain->rule('max')]);
        }
        $plain = (bool) preg_match('/^[\x00-\x7f]*$/', $typed);
        if (! $plain && ! $domain->rule('international')) {
            throw new Refused('letters');
        }
        if ($typed[0] === '-' || str_ends_with($typed, '-')) {
            throw new Refused('hyphen');
        }
        $label = $plain ? $typed : self::code($typed);
        if (! preg_match('/^[a-z0-9-]{1,63}$/', $label)) {
            throw new Refused($domain->rule('international') ? 'signs' : 'letters');
        }
        if ($domain->rule('pattern') !== '' && @preg_match(self::pattern($domain->rule('pattern')), $typed) !== 1) {
            throw new Refused('pattern');
        }
        if (self::isBlocked($typed, $domain->rule('ready') ? self::READY : [], $domain->rule('blocked'))) {
            throw new Refused('blocked');
        }

        return $label;
    }

    /** Letters of other writings in the way DNS can hold them (IDNA 2008). Mixed writings that imitate another name are refused. */
    private static function code(string $typed): string
    {
        // DNS could carry small pictures as well, but few programs can join with them.
        if (! preg_match('/^[\p{L}\p{M}\p{N}\x{200c}\x{200d}-]+$/u', $typed)) {
            throw new Refused('signs');
        }
        $code = idn_to_ascii($typed, IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ, INTL_IDNA_VARIANT_UTS46, $info);
        // DNS holds 63 signs, and letters of other writings take several each.
        if ((($info['errors'] ?? 0) & (IDNA_ERROR_LABEL_TOO_LONG | IDNA_ERROR_DOMAIN_NAME_TOO_LONG)) !== 0) {
            throw new Refused('long_code');
        }
        if ($code === false || ($info['errors'] ?? 0) !== 0) {
            throw new Refused('signs');
        }
        if ((new Spoofchecker)->isSuspicious($typed)) {
            throw new Refused('mixed');
        }

        return $code;
    }

    public static function shown(string $name): string
    {
        return str_contains($name, 'xn--') ? (idn_to_utf8($name, IDNA_NONTRANSITIONAL_TO_UNICODE) ?: $name) : $name;
    }

    public static function pattern(string $inner): string
    {
        return '/^(?:'.str_replace('/', '\/', $inner).')$/u';
    }

    /**
     * @param  list<string>  $ready  meant exactly, also with a number behind: node, node3
     * @param  list<string>  $own  * stands for anything: *word*
     */
    public static function isBlocked(string $typed, array $ready, array $own): bool
    {
        // "b-a-d" and "b4d" are read like "bad".
        $bare = str_replace('-', '', $typed);
        $forms = array_unique([$typed, $bare, strtr($bare, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't'])]);
        foreach ($forms as $form) {
            if (in_array($form, $ready, true) || in_array(rtrim($form, '0123456789'), $ready, true)) {
                return true;
            }
            foreach ($own as $word) {
                if (fnmatch(str_replace(['[', '\\', '?'], '', mb_strtolower(trim($word))), $form)) {
                    return true;
                }
            }
        }

        return false;
    }
}
