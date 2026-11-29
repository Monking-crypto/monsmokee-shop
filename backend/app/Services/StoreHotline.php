<?php
declare(strict_types=1);

namespace App\Services;

final class StoreHotline
{
    public static function normalize(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $normalized = preg_replace('/[^0-9+]/', '', $value);
        if (
            !is_string($normalized)
            || preg_match('/^\+?[0-9]{8,15}$/D', $normalized) !== 1
        ) {
            return null;
        }

        return $normalized;
    }
}
