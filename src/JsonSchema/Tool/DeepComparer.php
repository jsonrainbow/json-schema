<?php

declare(strict_types=1);

namespace JsonSchema\Tool;

class DeepComparer
{
    /**
     * @param mixed $left
     * @param mixed $right
     */
    public static function isEqual($left, $right): bool
    {
        if (is_string($left) || is_bool($left) || $left === null) {
            return $left === $right;
        }

        // JSON Schema compares numbers by their mathematical value.
        if (is_int($left) || is_float($left)) {
            return (is_int($right) || is_float($right))
                && self::normalizeNumber($left) === self::normalizeNumber($right);
        }

        if (is_array($left) && is_array($right)) {
            return self::isArrayEqual($left, $right);
        }

        if ($left instanceof \stdClass && $right instanceof \stdClass) {
            return self::isArrayEqual((array) $left, (array) $right);
        }

        return false;
    }

    /**
     * Whether any two items are equal in the sense of isEqual()
     *
     * Scalars are looked up by a key made of their type and value. Arrays and objects are compared
     * pairwise, but only with those of the same kind and size.
     *
     * @param array<mixed> $items
     */
    public static function hasDuplicates(array $items): bool
    {
        $scalars = [];
        $containers = [];

        foreach ($items as $item) {
            if (is_array($item) || is_object($item)) {
                $kind = is_array($item) ? 'array' : 'object';
                $size = count((array) $item);
                foreach ($containers[$kind][$size] ?? [] as $other) {
                    if (self::isEqual($other, $item)) {
                        return true;
                    }
                }
                $containers[$kind][$size][] = $item;
                continue;
            }

            if (is_float($item)) {
                $item = self::normalizeNumber($item);
                if (is_float($item) && is_nan($item)) {
                    continue;
                }
            }

            // pack() keeps the full precision of a float, unlike a cast to string
            $key = gettype($item) . ':' . (is_float($item) ? pack('E', $item) : $item);
            if (isset($scalars[$key])) {
                return true;
            }
            $scalars[$key] = true;
        }

        return false;
    }

    /**
     * Turns a float with an integral value into an integer, so that numbers can be compared
     * without casting integers to float, which loses precision above 2^53.
     *
     * @param int|float $number
     *
     * @return int|float
     */
    private static function normalizeNumber($number)
    {
        // PHP_INT_MIN is a power of two, so both bounds are exact as floats
        if (
            is_float($number)
            && $number >= (float) PHP_INT_MIN
            && $number < -(float) PHP_INT_MIN
            && floor($number) === $number
        ) {
            return (int) $number;
        }

        return $number;
    }

    /**
     * @param array<string|int, mixed> $left
     * @param array<string|int, mixed> $right
     */
    private static function isArrayEqual(array $left, array $right): bool
    {
        if (count($left) !== count($right)) {
            return false;
        }
        foreach ($left as $key => $value) {
            if (!array_key_exists($key, $right)) {
                return false;
            }

            if (!self::isEqual($value, $right[$key])) {
                return false;
            }
        }

        return true;
    }
}
