<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Drafts;

class Draft4Test extends BaseDraftTestCase
{
    /** @var bool */
    protected $validateSchema = true;

    /**
     * {@inheritdoc}
     */
    protected function getRelease(): int
    {
        return 4;
    }

    public function getInvalidTests(): \Generator
    {
        $skip = [
            // multipleOf compares with a fixed tolerance, which also accepts values very close to a multiple
            'multipleOf.json / multipleOf instance much smaller than the divisor / 1e-20 is not a multiple of 1',
            'multipleOf.json / multipleOf instance very close to a multiple / 8.75000000000001 is not multiple of 0.25',
            // Optional: the . of a pattern matches \r, U+2028 and U+2029, unlike in ECMA 262
            'optional/ecmascript-regex.json / ECMA 262 regex . does not match line terminators / carriage return does not match',
            'optional/ecmascript-regex.json / ECMA 262 regex . does not match line terminators / line separator does not match',
            'optional/ecmascript-regex.json / ECMA 262 regex . does not match line terminators / paragraph separator does not match',
            // Legacy additionalItems still applies when items is a single schema, changing it is a BC break
            'items.json / when items is schema, additionalItems does nothing / invalid with a array of mixed types',
        ];

        foreach (parent::getInvalidTests() as $name => $testcase) {
            if (in_array($name, $skip, true)) {
                continue;
            }
            yield $name => $testcase;
        }
    }

    public function getInvalidForAssocTests(): \Generator
    {
        $skip = [
            'type.json / object type matches objects / an array is not an object',
            'type.json / array type matches arrays / an object is not an array',
        ];

        foreach (parent::getInvalidForAssocTests() as $name => $testcase) {
            if (in_array($name, $skip, true)) {
                continue;
            }
            yield $name => $testcase;
        }
    }

    public function getValidTests(): \Generator
    {
        $skip = [];

        if ($this->is32Bit()) {
            $skip[] = 'multipleOf.json / small multiple of large integer / any integer is a multiple of 1e-8'; // Test case contains a number which doesn't fit in 32 bits
        }

        foreach (parent::getValidTests() as $name => $testcase) {
            if (in_array($name, $skip, true)) {
                continue;
            }
            yield $name => $testcase;
        }
    }

    public function getValidForAssocTests(): \Generator
    {
        $skip = [
            'minProperties.json / minProperties validation / ignores arrays',
            'required.json / required properties whose names are Javascript object property names / ignores arrays',
            'required.json / required validation / ignores arrays',
            'type.json / object type matches objects / an array is not an object',
            'type.json / array type matches arrays / an object is not an array',
        ];

        foreach (parent::getValidForAssocTests() as $name => $testcase) {
            if (in_array($name, $skip, true)) {
                continue;
            }
            yield $name => $testcase;
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function getSkippedTests(): array
    {
        return [
            // Optional
            'bignum.json',
            'float-overflow.json',
            'zero-terminated-floats.json',
        ];
    }
}
