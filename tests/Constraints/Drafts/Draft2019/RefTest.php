<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Constraints\Drafts\Draft2019;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Constraints\Drafts\Draft2019\Factory;
use JsonSchema\DraftIdentifiers;
use JsonSchema\Exception\UnresolvableJsonPointerException;
use JsonSchema\SchemaStorageInterface;
use JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

class RefTest extends TestCase
{
    /**
     * @dataProvider provideChains
     *
     * @param list<array{string, string}> $expectedErrors
     */
    public function testKeywordsNextToEachRefOfAChainApply(string $schema, string $data, array $expectedErrors): void
    {
        self::assertSame($expectedErrors, $this->validate(DraftIdentifiers::DRAFT_2019_09, $schema, $data));
    }

    /**
     * @return \Generator<string, array{string, string, list<array{string, string}>}>
     */
    public static function provideChains(): \Generator
    {
        $chain = '{"$ref": "#/$defs/a", "$defs": {
            "a": {"$ref": "#/$defs/b", "maximum": 3},
            "b": {"$ref": "#/$defs/c", "minimum": 1},
            "c": {"type": "integer"}
        }}';
        yield 'valid' => [$chain, '2', []];
        yield 'invalid by the first schema' => [$chain, '5', [['', 'maximum']]];
        yield 'invalid by the second schema' => [$chain, '0', [['', 'minimum']]];
        yield 'invalid by the last schema' => [$chain, '"x"', [['', 'type']]];

        $anchors = '{"$ref": "#a", "$defs": {
            "a": {"$anchor": "a", "$ref": "#b", "maximum": 3},
            "b": {"$anchor": "b", "type": "integer"}
        }}';
        yield 'valid with anchors' => [$anchors, '2', []];
        yield 'invalid with anchors' => [$anchors, '5', [['', 'maximum']]];

        $boolean = '{"$ref": "#/$defs/a", "$defs": {"a": {"$ref": "#/$defs/b", "maximum": 3}, "b": true}}';
        yield 'valid with a boolean schema' => [$boolean, '2', []];
        yield 'invalid with a boolean schema' => [$boolean, '5', [['', 'maximum']]];

        $recursive = '{"$ref": "#/$defs/node", "$defs": {
            "node": {"$ref": "#/$defs/base", "required": ["name"]},
            "base": {"properties": {"child": {"$ref": "#/$defs/node"}}}
        }}';
        yield 'valid recursive data' => [$recursive, '{"name": "a", "child": {"name": "b"}}', []];
        yield 'invalid recursive data' => [$recursive, '{"name": "a", "child": {}}', [['/child/name', 'required']]];

        $properties = '{"$ref": "#/$defs/a", "unevaluatedProperties": false, "$defs": {
            "a": {"$ref": "#/$defs/b", "properties": {"foo": true}},
            "b": {"properties": {"bar": true}}
        }}';
        yield 'evaluated properties' => [$properties, '{"foo": 1, "bar": 2}', []];
        yield 'unevaluated property' => [$properties, '{"foo": 1, "bar": 2, "baz": 3}', [['/baz', 'unevaluatedProperties']]];

        $items = '{"$ref": "#/$defs/a", "unevaluatedItems": false, "$defs": {
            "a": {"$ref": "#/$defs/b", "items": [true, true]},
            "b": {"items": [true]}
        }}';
        yield 'evaluated items' => [$items, '[1, 2]', []];
        yield 'unevaluated item' => [$items, '[1, 2, 3]', [['/2', 'unevaluatedItems']]];
    }

    public function testKeywordsNextToARefAreIgnoredUpToDraft07(): void
    {
        $schema = '{"$ref": "#/definitions/a", "definitions": {"a": {"$ref": "#/definitions/b", "maximum": 3}, "b": {"type": "integer"}}}';

        self::assertSame([], $this->validate(DraftIdentifiers::DRAFT_7, $schema, '5'));
        self::assertSame([['', 'type']], $this->validate(DraftIdentifiers::DRAFT_7, $schema, '"x"'));
    }

    /**
     * @dataProvider provideBrokenChains
     */
    public function testBrokenChainThrows(string $schema): void
    {
        $this->expectException(UnresolvableJsonPointerException::class);

        $this->validate(DraftIdentifiers::DRAFT_2019_09, $schema, '5');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideBrokenChains(): array
    {
        return [
            'infinite' => ['{"$ref": "#/$defs/a", "$defs": {"a": {"$ref": "#/$defs/b", "maximum": 3}, "b": {"$ref": "#/$defs/a", "minimum": 1}}}'],
            'infinite after the first schema' => ['{"$ref": "#/$defs/a", "$defs": {"a": {"$ref": "#/$defs/b"}, "b": {"$ref": "#/$defs/b"}}}'],
            'unresolvable' => ['{"$ref": "#/$defs/a", "$defs": {"a": {"$ref": "#/$defs/missing", "maximum": 3}}}'],
        ];
    }

    public function testOtherSchemaStorageResolvesTheWholeChain(): void
    {
        $schema = (object) ['$ref' => '#/$defs/a'];
        $resolvedSchema = (object) ['type' => 'integer'];
        $schemaStorage = $this->createMock(SchemaStorageInterface::class);
        $schemaStorage->expects(self::once())->method('resolveRefSchema')->with($schema)->willReturn($resolvedSchema);

        self::assertSame($resolvedSchema, (new Factory($schemaStorage))->resolveRefTarget($schema));
    }

    /**
     * @return list<array{string, string}>
     */
    private function validate(string $dialect, string $schema, string $data): array
    {
        $decodedSchema = json_decode($schema);
        $decodedSchema->{'$schema'} = $dialect;
        $decodedData = json_decode($data);

        $validator = new Validator();
        $validator->validate($decodedData, $decodedSchema, Constraint::CHECK_MODE_STRICT);

        return array_map(static function (array $error): array {
            return [$error['pointer'], $error['constraint']['name']];
        }, $validator->getErrors());
    }
}
