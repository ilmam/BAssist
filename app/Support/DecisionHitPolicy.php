<?php

namespace App\Support;

/**
 * How a decision table picks its row: exactly one matches, the first match wins, or several may
 * match but must agree.
 */
final class DecisionHitPolicy
{
    public const UNIQUE = 'unique';

    public const FIRST = 'first';

    public const ANY = 'any';

    /** @return list<string> */
    public static function values(): array
    {
        return [self::UNIQUE, self::FIRST, self::ANY];
    }

    public static function default(): string
    {
        return self::UNIQUE;
    }

    /** @return array<string, string> */
    public static function selectOptions(): array
    {
        return [
            self::UNIQUE => 'Unique: exactly one row matches',
            self::FIRST => 'First: the first matching row wins',
            self::ANY => 'Any: several rows may match but must agree',
        ];
    }

    public static function label(string $code): string
    {
        return self::selectOptions()[$code] ?? $code;
    }
}
