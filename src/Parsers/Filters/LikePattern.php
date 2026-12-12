<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Parsers\Filters;

final class LikePattern
{
    /**
     * Matches the value anywhere, taking its own % and _ literally rather than as wildcards.
     */
    public static function containing(string $value): string
    {
        return '%'.addcslashes($value, '\\%_').'%';
    }
}
