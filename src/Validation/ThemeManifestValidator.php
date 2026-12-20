<?php

namespace Nlk\Theme\Validation;

class ThemeManifestValidator
{
    /**
     * @param  array<string, mixed> $manifest
     * @return array{valid: bool, errors: string[]}
     */
    public static function validate(array $manifest): array
    {
        $errors = [];

        if (empty($manifest['name']) || !is_string($manifest['name'])) {
            $errors[] = 'Manifest requires a non-empty string "name".';
        }

        if (isset($manifest['prefix']) && (!is_string($manifest['prefix']) || !preg_match('/^[a-z0-9_-]{2,24}$/i', $manifest['prefix']))) {
            $errors[] = 'Manifest "prefix" must be 2-24 alphanumeric, dash, or underscore characters.';
        }

        if (isset($manifest['fallbacks']) && is_array($manifest['fallbacks'])) {
            foreach ($manifest['fallbacks'] as $slot => $path) {
                if (!is_string($path) || $path === '') {
                    $errors[] = "Fallback '{$slot}' must be a non-empty string.";
                    continue;
                }
                if (str_contains($path, '..')) {
                    $errors[] = "Fallback '{$slot}' contains path traversal sequence.";
                }
                if (str_contains(strtolower($path), 'ortak.jpg')) {
                    $errors[] = "Fallback '{$slot}' must not reference legacy ortak.jpg; use assets/images/noimages.jpg.";
                }
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }
}