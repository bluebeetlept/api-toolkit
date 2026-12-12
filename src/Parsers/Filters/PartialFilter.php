<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Parsers\Filters;

use Illuminate\Database\Eloquent\Builder;

final readonly class PartialFilter implements Filter
{
    public function apply(Builder $query, string $field, mixed $value): void
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return;
        }

        $query->where($field, 'LIKE', LikePattern::containing((string) $value));
    }
}
