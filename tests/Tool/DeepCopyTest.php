<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool;

use JsonSchema\Tool\DeepCopy;
use PHPUnit\Framework\TestCase;

class DeepCopyTest extends TestCase
{
    public function testCanDeepCopyObject(): void
    {
        $input = (object) ['foo' => 'bar'];

        $result = DeepCopy::copyOf($input);

        self::assertEquals($input, $result);
        self::assertNotSame($input, $result);
    }

    public function testCanDeepCopyObjectWithChildObject(): void
    {
        $child = (object) ['bar' => 'baz'];
        $input = (object) ['foo' => $child];

        $result = DeepCopy::copyOf($input);

        self::assertEquals($input, $result);
        self::assertNotSame($input, $result);
        self::assertEquals($input->foo, $result->foo);
        self::assertNotSame($input->foo, $result->foo);
    }

    public function testCanDeepCopyArray(): void
    {
        $input = ['foo' => 'bar'];

        $result = DeepCopy::copyOf($input);

        self::assertEquals($input, $result);
    }

    public function testCanDeepCopyArrayWithNestedArray(): void
    {
        $nested = ['bar' => 'baz'];
        $input = ['foo' => $nested];

        $result = DeepCopy::copyOf($input);

        self::assertEquals($input, $result);
    }

    /**
     * @dataProvider provideMixedArraysAndObjects
     *
     * @param mixed $input
     */
    public function testKeepsArraysAndObjectsApart($input): void
    {
        $result = DeepCopy::copyOf($input);

        self::assertSame(var_export($input, true), var_export($result, true));
    }

    public function provideMixedArraysAndObjects(): \Generator
    {
        yield 'associative array in a list' => [[['k' => 1]]];
        yield 'associative array in an object' => [(object) ['foo' => ['k' => [1, 2]]]];
        yield 'object in an associative array' => [['foo' => (object) ['k' => 1]]];
        yield 'empty array and object' => [['foo' => [], 'bar' => new \stdClass()]];
        yield 'numeric keys' => [[3 => ['5' => 'a']]];
    }
}
