<?php

declare(strict_types=1);

namespace Subdomains;

use Illuminate\Validation\Rule;
use Pterodactyl\Extensions\Fields;

/** What the owner says about one egg. Empty: the name of the egg decides. */
final class EggFields extends Fields
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['kind' => ['nullable', Rule::in(array_keys(Kind::all()))]];
    }
}
