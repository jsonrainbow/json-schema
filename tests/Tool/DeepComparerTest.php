<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool;

use JsonSchema\Tool\DeepComparer;
use PHPUnit\Framework\TestCase;

class DeepComparerTest extends TestCase
{
    /**
     * @dataProvider equalDataProvider
     */
    public function testComparesDeepEqualForEqualLeftAndRight($left, $right): void
    {
        self::assertTrue(DeepComparer::isEqual($left, $right));
    }

    /**
     * @dataProvider notEqualDataProvider
     */
    public function testComparesDeepEqualForNotEqualLeftAndRight($left, $right): void
    {
        self::assertFalse(DeepComparer::isEqual($left, $right));
    }

    /**
     * @dataProvider equalDataProvider
     */
    public function testFindsEqualItems($left, $right): void
    {
        self::assertTrue(DeepComparer::hasDuplicates([$left, 'other', $right]));
        self::assertTrue(DeepComparer::hasDuplicates([$right, 'other', $left]));
    }

    /**
     * @dataProvider notEqualDataProvider
     */
    public function testFindsNoDuplicatesInNotEqualItems($left, $right): void
    {
        self::assertFalse(DeepComparer::hasDuplicates([$left, 'other', $right]));
        self::assertFalse(DeepComparer::hasDuplicates([$right, 'other', $left]));
    }

    public function testFindsNoDuplicatesInAnEmptyList(): void
    {
        self::assertFalse(DeepComparer::hasDuplicates([]));
    }

    public function equalDataProvider(): \Generator
    {
        yield 'Null null' => [null, null];
        yield 'Boolean true' => [true, true];
        yield 'Boolean false' => [false, false];

        yield 'Integer one' => [1, 1];
        yield 'Integer INT MIN' => [PHP_INT_MIN, PHP_INT_MIN];
        yield 'Integer INT MAX' => [PHP_INT_MAX, PHP_INT_MAX];

        yield 'Integer and equivalent float' => [1, 1.0];
        yield 'Float and equivalent integer' => [1.0, 1];
        yield 'Float PI' => [M_PI, M_PI];
        yield 'Float above the integer range' => [1e300, 1e300];
        yield 'Integer INT MIN and equal float' => [PHP_INT_MIN, (float) PHP_INT_MIN];
        yield 'Zero and negative zero' => [0.0, -0.0];

        yield 'String' => ['hello world!', 'hello world!'];

        yield 'array of integer' => [[1, 2, 3], [1, 2, 3]];
        yield 'object of integer' => [(object) [1, 2, 3], (object) [1, 2, 3]];

        yield 'array of integer and equal floats' => [[1, 2], [1.0, 2.0]];
        yield 'object with a different property order' => [(object) ['a' => 1, 'b' => 2], (object) ['b' => 2, 'a' => 1]];

        yield 'nested objects of integers' => [
            (object) [1 => (object) range(1, 10), 2 => (object) range(50, 60)],
            (object) [1 => (object) range(1, 10), 2 => (object) range(50, 60)],
        ];
    }

    public function notEqualDataProvider(): \Generator
    {
        yield 'Null true' => [null, true];
        yield 'Boolean true/false' => [true, false];

        yield 'Integer and boolean' => [1, true];
        yield 'Integer one/two' => [1, 2];
        yield 'Integer INT MIN/MAX' => [PHP_INT_MIN, PHP_INT_MAX];

        // equal when cast to float
        yield 'Integer INT MAX and its predecessor' => [PHP_INT_MAX, PHP_INT_MAX - 1];
        yield 'Integer INT MAX and the float above it' => [PHP_INT_MAX, -(float) PHP_INT_MIN];

        yield 'Float PI/' => [M_PI, M_E];
        yield 'Floats equal in the default precision' => [0.3, 0.1 + 0.2];
        yield 'NAN' => [NAN, NAN];

        yield 'String' => ['hello world!', 'hell0 w0rld!'];
        yield 'Numeric strings with different spelling' => ['01', '1'];
        yield 'Numeric string and integer' => ['1', 1];
        yield 'Integer and numeric string' => [1, '1'];

        yield 'Null and empty string' => [null, ''];
        yield 'Boolean false and zero' => [false, 0];
        yield 'Empty array and empty object' => [[], (object) []];

        yield 'array of integer with smaller left side' => [[1, 3], [1, 2, 3]];
        yield 'array of integer with smaller right side' => [[1, 2, 3], [1, 3]];
        yield 'object of integer with smaller left side' => [(object) [1, 3], (object) [1, 2, 3]];
        yield 'object of integer with smaller right side' => [(object) [1, 2, 3], (object) [1, 3]];

        yield 'nested objects of integers with different left hand side' => [
            (object) [1 => (object) range(1, 10), 2 => (object) range(50, 60, 2)],
            (object) [1 => (object) range(1, 10), 2 => (object) range(50, 60)],
        ];
        yield 'nested objects of integers with different right hand side' => [
            (object) [1 => (object) range(1, 10), 2 => (object) range(50, 60)],
            (object) [1 => (object) range(1, 10), 2 => (object) range(50, 60, 2)],
        ];

        $options = [
            'boolean' => true,
            'integer' => 42,
            'float' => M_PI,
            'string' => 'hello world!',
            'array' => [1, 2, 3],
            'object' => (object) [1, 2, 3],
        ];

        foreach ($options as $leftType => $leftValue) {
            foreach ($options as $rightType => $rightValue) {
                if ($leftType === $rightType) {
                    continue;
                }

                yield sprintf('%s vs. %s', $leftType, $rightType) => [$leftValue, $rightValue];
            }
        }
    }
}
