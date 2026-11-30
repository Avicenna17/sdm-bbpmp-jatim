<?php

namespace App\Domain\Pak\Rules;

use Illuminate\Validation\ValidationException;

final class LedgerPersistenceValues
{
    public const SNAPSHOT_SCHEMA_VERSION = 1;

    public const LEDGER_CONTRACT_VERSION = 1;

    public const UNSIGNED_INTEGER_MAX = 4294967295;

    public const TEXT_MAX_BYTES = 65535;

    public static function reject(string $field): never
    {
        throw ValidationException::withMessages([$field => 'INVALID_LEDGER_PERSISTENCE']);
    }

    /** Storage capacity, not a regulatory digit/character limit. Never truncate. */
    public static function textBytes(mixed $value, string $field): void
    {
        if (! is_string($value) || strlen($value) > self::TEXT_MAX_BYTES) {
            self::reject($field);
        }
    }

    public static function revisionReason(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            self::reject('revision_reason');
        }
        $value = trim($value);
        self::textBytes($value, 'revision_reason');

        return $value;
    }

    /** Accept canonical database integer strings too, without lossy casts. */
    public static function integer(mixed $value, string $field, int $minimum = 0, int $maximum = PHP_INT_MAX): int
    {
        if ((! is_int($value) && (! is_string($value) || ! preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value)))
            || filter_var($value, FILTER_VALIDATE_INT) === false) {
            self::reject($field);
        }
        $integer = (int) $value;
        if ($integer < $minimum || $integer > $maximum) {
            self::reject($field);
        }

        return $integer;
    }

    public static function fingerprint(mixed $value, string $field): void
    {
        if (! is_string($value) || ! preg_match('/\A[0-9a-f]{64}\z/', $value)) {
            self::reject($field);
        }
    }
}
