<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class EditorialPostInput
{
    public const SOURCE_URL_PATTERN = '~^https?://~i';
    private const SOURCE_FIELDS = [
        'title' => 240,
        'url' => 2048,
        'publisher' => 140,
        'accessed_at' => 40,
        'excerpt' => 600,
    ];

    public static function normalizeSources(mixed $raw, bool $strict = false): array
    {
        if (! is_array($raw)) {
            if ($strict) {
                throw ValidationException::withMessages(['sources' => 'Sources must be an array.']);
            }

            return [];
        }

        $sources = [];
        $errors = [];
        foreach ($raw as $index => $item) {
            if (! is_array($item)) {
                $errors["sources.$index"] = 'Each source must be an object.';
                continue;
            }

            $source = [];
            foreach (self::SOURCE_FIELDS as $field => $limit) {
                $value = $item[$field] ?? null;
                $text = is_string($value) ? trim($value) : '';
                $required = $field === 'title' || $field === 'url';
                if ($text === '' && ! $required && ($value === null || is_string($value))) {
                    continue;
                }

                if ($text === '' || mb_strlen($text) > $limit || str_contains($text, "\0")) {
                    $errors["sources.$index.$field"] = "Provide a valid $field of at most $limit characters.";
                    continue;
                }

                if ($field === 'url' && (! preg_match(self::SOURCE_URL_PATTERN, $text) || ! filter_var($text, FILTER_VALIDATE_URL))) {
                    $errors["sources.$index.url"] = 'Provide a valid HTTP or HTTPS URL.';
                    continue;
                }

                $source[$field] = $text;
            }

            if (isset($source['title'], $source['url'])) {
                $sources[] = $source;
            }
        }

        if ($strict && $errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $sources;
    }
}
