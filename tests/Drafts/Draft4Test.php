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
            // RFC 3986 reference resolution: dot segments and network-path references in $ref aren't resolved
            'id-legacy.json / $ref ending in a parent directory segment (id) / a non-string is invalid',
            'id-legacy.json / $ref ending in a current directory segment (id) / a non-string is invalid',
            'id-legacy.json / $ref with a network-path reference (id) / a non-string is invalid',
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
        $skip = [
            // RFC 3986 reference resolution: dot segments and network-path references in $ref aren't resolved
            'id-legacy.json / $ref ending in a parent directory segment (id) / a string is valid',
            'id-legacy.json / $ref ending in a current directory segment (id) / a string is valid',
            'id-legacy.json / $ref with a network-path reference (id) / a string is valid',
        ];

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
