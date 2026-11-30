<?php

namespace App\Support;

class AgentContentInput
{
    public static function isSafeUrl(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/[\x00-\x20\x7f]/', $value) || str_contains($value, '\\')) {
            return false;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return true;
        }

        return preg_match(EditorialPostInput::SOURCE_URL_PATTERN, $value) === 1
            && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }
}
