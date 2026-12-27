<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Aritmetică zecimală exactă (fără float).
 * Reguli: cantități și costuri unitare la 6 zecimale, valori în lei la 2 zecimale, rotunjire HALF_UP.
 */
final class Dec
{
    public const QTY = 6;
    public const MONEY = 2;

    public static function of(string|int|float|BigDecimal|null $v): BigDecimal
    {
        return $v instanceof BigDecimal ? $v : BigDecimal::of($v === null || $v === '' ? '0' : (string) $v);
    }

    public static function qty(string|int|float|BigDecimal|null $v): string
    {
        return (string) self::of($v)->toScale(self::QTY, RoundingMode::HalfUp);
    }

    public static function money(string|int|float|BigDecimal|null $v): string
    {
        return (string) self::of($v)->toScale(self::MONEY, RoundingMode::HalfUp);
    }

    /** Lei (2 zecimale) → bani întregi. */
    public static function toBani(string|int|float|BigDecimal|null $v): int
    {
        return self::of($v)->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /** Bani întregi → lei cu 2 zecimale. */
    public static function fromBani(int|string $bani): string
    {
        return (string) self::of($bani)->dividedBy(100, self::MONEY, RoundingMode::HalfUp);
    }

    public static function add($a, $b): string
    {
        return self::qty(self::of($a)->plus(self::of($b)));
    }

    public static function sub($a, $b): string
    {
        return self::qty(self::of($a)->minus(self::of($b)));
    }

    public static function mul($a, $b): string
    {
        return self::qty(self::of($a)->multipliedBy(self::of($b)));
    }

    public static function div($a, $b): string
    {
        return (string) self::of($a)->dividedBy(self::of($b), self::QTY, RoundingMode::HalfUp);
    }

    public static function neg($a): string
    {
        return self::qty(self::of($a)->negated());
    }

    public static function cmp($a, $b): int
    {
        return self::of($a)->compareTo(self::of($b));
    }

    public static function isZero($a): bool
    {
        return self::of($a)->isZero();
    }
}
