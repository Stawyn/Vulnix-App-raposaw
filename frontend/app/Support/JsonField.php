<?php

namespace App\Support;

/**
 * Normaliza colunas JSON do SQLite para objeto em views legadas.
 */
final class JsonField
{
    public static function object(mixed $value): ?object
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_object($value)) {
            return $value;
        }

        if (is_array($value)) {
            return (object) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $decoded = json_decode($value);

        return is_object($decoded) ? $decoded : null;
    }
}
