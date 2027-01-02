<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool;

use JsonSchema\Tool\Divisibility;
use PHPUnit\Framework\TestCase;

class DivisibilityTest extends TestCase
{
    /**
     * @dataProvider multipleDataProvider
     *
     * @param int|float $number
     * @param int|float $divisor
     */
    public function testMultiple($number, $divisor): void
    {
        self::assertTrue(Divisibility::isMultipleOf($number, $divisor));
    }

    /**
     * @dataProvider notMultipleDataProvider
     *
     * @param int|float $number
     * @param int|float $divisor
     */
    public function testNotMultiple($number, $divisor): void
    {
        self::assertFalse(Divisibility::isMultipleOf($number, $divisor));
    }

    public static function multipleDataProvider(): \Generator
    {
        yield 'Integers' => [10, 2];
        yield 'Largest integer' => [PHP_INT_MAX, PHP_INT_MAX];
        yield 'Smallest integer and minus one' => [PHP_INT_MIN, -1];
        yield 'Integer and float' => [10, 2.5];
        yield 'Negative number' => [-7.5, 2.5];
        yield 'Negative divisor' => [7.5, -2.5];
        yield 'Zero' => [0, 1.5];
        yield 'Zero as float' => [0.0, 0.1];
        yield 'Decimals' => [0.0075, 0.0001];
        yield 'Large decimal' => [1000000.07, 0.01];
        yield 'Very small numbers' => [4e-8, 1e-8];
        yield 'Large number and very small divisor' => [12391239123.0, 1e-8];
        yield 'Calculated float with a rounding error' => [0.1 + 0.2, 0.1];
        yield 'Integral floats above 2^53' => [3e20, 3];
        yield 'Quotient that overflows, but the number is a multiple' => [1e308, 0.5];
    }

    public static function notMultipleDataProvider(): \Generator
    {
        yield 'Integers' => [7, 2];
        yield 'Largest integer' => [PHP_INT_MAX, 2];
        yield 'Integer and float' => [35, 1.5];
        yield 'Decimals' => [0.00751, 0.0001];
        yield 'Large decimal' => [1000000.075, 0.01];
        yield 'Very small numbers' => [1.5e-8, 1e-8];
        yield 'Very close to a multiple' => [8.75000000000001, 0.25];
        yield 'Much smaller than the divisor' => [1e-20, 1];
        yield 'Integral floats above 2^53' => [1e20, 3];
        yield 'Quotient that overflows' => [1e308, 0.123456789];
        yield 'Zero divisor' => [5, 0];
        yield 'Zero divisor as float' => [5.5, 0.0];
    }
}
