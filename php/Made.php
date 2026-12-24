<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Database\Eloquent\Model;

/**
 * A record we made at a provider.
 *
 * @property int $id
 * @property int $name_id
 * @property string $type
 * @property string $host
 * @property string $content
 * @property int $ttl
 * @property string|null $remote
 * @property string|null $mark
 * @property string|null $next
 */
final class Made extends Model
{
    protected $table = 'subdomains_records';

    protected $guarded = [];

    protected $casts = ['ttl' => 'integer'];
}
