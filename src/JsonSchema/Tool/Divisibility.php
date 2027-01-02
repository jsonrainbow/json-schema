<?php

declare(strict_types=1);

namespace JsonSchema\Tool;

/**
 * @internal
 */
class Divisibility
{
    /**
     * @param int|float $number
     * @param int|float $divisor
     */
    public static function isMultipleOf($number, $divisor): bool
    {
        if ($divisor == 0) {
            return false;
        }

        if (is_int($number) && is_int($divisor)) {
            return $number % $divisor === 0;
        }

        $number = (float) $number;
        $divisor = (float) $divisor;

        // fmod() is exact, so a zero remainder is conclusive, and for integral values any remainder is
        if (fmod($number, $divisor) == 0.0) {
            return true;
        }
        if (floor($number) === $number && floor($divisor) === $divisor) {
            return false;
        }

        // Decimals such as 0.01 are not exact as floats, so allow for the rounding error of the quotient
        $quotient = $number / $divisor;

        return is_finite($quotient) && abs($quotient - round($quotient)) <= 4 * PHP_FLOAT_EPSILON * abs($quotient);
    }
}
