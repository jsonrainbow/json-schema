<?php

declare(strict_types=1);

namespace JsonSchema\Tests;

use JsonSchema\DraftIdentifiers;
use JsonSchema\Exception\UnresolvableJsonPointerException;
use JsonSchema\SchemaStorage;
use JsonSchema\Uri\UriRetriever;
use JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

class SchemaStorageTest extends TestCase
{
    public function testResolveRef(): void
    {
        $mainSchema = $this->getMainSchema();
        $mainSchemaPath = 'http://www.example.com/schema.json';

        $uriRetriever = $this->prophesize(\JsonSchema\UriRetrieverInterface::class);
        $uriRetriever->retrieve($mainSchemaPath)->willReturn($mainSchema)->shouldBeCalled();

        $schemaStorage = new SchemaStorage($uriRetriever->reveal());

        $this->assertEquals(
            (object) ['type' => 'string'],
            $schemaStorage->resolveRef("$mainSchemaPath#/definitions/house/properties/door")
        );
    }

    public function testResolveTopRef(): void
    {
        $input = json_decode('{"propertyOne":"notANumber"}');
        $schema = json_decode('{"$ref":"#/definition","definition":{"properties":{"propertyOne":{"type":"number"}}}}');
        $v = new Validator();
        $v->validate($input, $schema);
        $this->assertFalse($v->isValid());
    }

    /**
     * @depends testResolveRef
     */
    public function testSchemaWithLocalAndExternalReferencesWithCircularReference(): void
    {
        $mainSchema = $this->getMainSchema();
        $schema2 = $this->getSchema2();
        $schema3 = $this->getSchema3();

        $mainSchemaPath = 'http://www.example.com/schema.json';
        $schema2Path = 'http://www.my-domain.com/schema2.json';
        $schema3Path = 'http://www.my-domain.com/schema3.json';

        /** @var UriRetriever $uriRetriever */
        $uriRetriever = $this->prophesize(\JsonSchema\UriRetrieverInterface::class);
        $uriRetriever->retrieve($mainSchemaPath)->willReturn($mainSchema)->shouldBeCalled();
        $uriRetriever->retrieve($schema2Path)->willReturn($schema2)->shouldBeCalled();
        $uriRetriever->retrieve($schema3Path)->willReturn($schema3)->shouldBeCalled();

        $schemaStorage = new SchemaStorage($uriRetriever->reveal());

        // remote ref
        $this->assertEquals(
            $schemaStorage->resolveRef("$schema2Path#/definitions/car"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/car")
        );
        $this->assertEquals(
            $schemaStorage->resolveRef("$schema3Path#/wheel"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/car/properties/wheel")
        );

        // properties ref
        $this->assertEquals(
            $schemaStorage->resolveRef("$mainSchemaPath#/definitions/yardproperties"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/yard/properties")
        );

        // local ref with overriding
        $this->assertEquals(
            $schemaStorage->resolveRef("$mainSchemaPath#/definitions/house/additionalProperties"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/house/additionalProperties")
        );
        $this->assertEquals(
            $schemaStorage->resolveRef("$mainSchemaPath#/definitions/house/properties"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/house/properties")
        );

        // recursive ref
        $this->assertEquals(
            $schemaStorage->resolveRef("$mainSchemaPath#/definitions/house"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/house/properties/house")
        );

        $this->assertEquals(
            $schemaStorage->resolveRef("$mainSchemaPath#/definitions/house"),
            $schemaStorage->resolveRef("$mainSchemaPath#/properties/house/properties/house/properties/house")
        );
    }

    public function testUnresolvableJsonPointExceptionShouldBeThrown(): void
    {
        $this->expectException(\JsonSchema\Exception\UnresolvableJsonPointerException::class);
        $this->expectExceptionMessage('File: http://www.example.com/schema.json is found, but could not resolve fragment: #/definitions/car');

        $mainSchema = $this->getInvalidSchema();
        $mainSchemaPath = 'http://www.example.com/schema.json';

        $uriRetriever = $this->prophesize(\JsonSchema\UriRetrieverInterface::class);
        $uriRetriever->retrieve($mainSchemaPath)
            ->willReturn($mainSchema)
            ->shouldBeCalled();

        $schemaStorage = new SchemaStorage($uriRetriever->reveal());
        $schemaStorage->resolveRef("$mainSchemaPath#/definitions/car");
    }

    public function testResolveRefWithNoAssociatedFileName(): void
    {
        $this->expectException(\JsonSchema\Exception\UnresolvableJsonPointerException::class);
        $this->expectExceptionMessage("Could not resolve fragment '#': no file is defined");

        $schemaStorage = new SchemaStorage();
        $schemaStorage->resolveRef('#');
    }

    private function getMainSchema(): object
    {
        return (object) [
            'version' => 'v1',
            '$schema' => DraftIdentifiers::DRAFT_4,
            'id' => 'http://www.example.com/schema.json',
            'type' => 'object',
            'additionalProperties' => true,
            'required' => [
                'car'
            ],
            'properties' => (object) [
                'car' => (object) [
                    '$ref' => 'http://www.my-domain.com/schema2.json#/definitions/car'
                ],
                'house' => (object) [
                    'additionalProperties' => true,
                    '$ref' => '#/definitions/house'
                ],
                'yard' => (object) [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => (object) [
                        '$ref' => '#/definitions/yardproperties'
                    ]
                ]
            ],
            'definitions' => (object) [
                'house'  => (object) [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'door',
                        'window'
                    ],
                    'properties' => (object) [
                        'door' => (object) [
                            'type' => 'string'
                        ],
                        'window' => (object) [
                            'type' => 'string'
                        ],
                        'house' => (object) [
                            '$ref' => '#/definitions/house'
                        ]
                    ]
                ],
                'yardproperties' => (object) [
                    'tree'=>(object) [
                        'type' => 'string'
                    ],
                    'pool'=>(object) [
                        'type' => 'string'
                    ]
                ]
            ]
        ];
    }

    private function getSchema2(): object
    {
        return (object) [
            'version' => 'v1',
            '$schema' => DraftIdentifiers::DRAFT_4,
            'id' => 'http://www.my-domain.com/schema2.json',
            'definitions' => (object) [
                'car' => (object) [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'properties' => (object) [
                        'id' => (object) [
                            'type' => 'integer'
                        ],
                        'name' => (object) [
                            'type' => 'string',
                            'minLength' => 1
                        ],
                        'wheel' => (object) [
                            '$ref' => './schema3.json#/wheel'
                        ]
                    ]
                ]
            ]
        ];
    }

    private function getSchema3(): object
    {
        return (object) [
            'version' => 'v1',
            '$schema' => DraftIdentifiers::DRAFT_4,
            'title' => 'wheel',
            'wheel' => (object) [
                'properties' => (object) [
                    'spokes' => (object) [
                        'type' => 'integer'
                    ],
                    'size' => (object) [
                        'type' => 'integer'
                    ],
                    'car' => (object) [
                        '$ref' => './schema2.json#/definitions/car'
                    ]
                ]
            ]
        ];
    }

    private function getInvalidSchema(): object
    {
        return (object) [
            'version' => 'v1',
            '$schema' => DraftIdentifiers::DRAFT_4,
            'type' => 'object',
            'properties' => (object) [
                'spokes' => (object) [
                    'type' => 'integer'
                ],
                'size' => (object) [
                    'type' => 'integer'
                ],
                'car' => (object) [
                    '$ref' => '#/definitions/car'
                ]
            ],
            'definitions' => (object) [
                'date' => (object) [
                    'type' => 'string',
                    'pattern' => '^[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[1-2][0-9]|3[0-1])$'
                ]
            ]
        ];
    }

    public function testGetUriRetriever(): void
    {
        $s = new SchemaStorage();
        $s->addSchema(DraftIdentifiers::DRAFT_4);
        $this->assertInstanceOf(\JsonSchema\Uri\UriRetriever::class, $s->getUriRetriever());
    }

    public function testGetUriResolver(): void
    {
        $s = new SchemaStorage();
        $s->addSchema(DraftIdentifiers::DRAFT_4);
        $this->assertInstanceOf(\JsonSchema\Uri\UriResolver::class, $s->getUriResolver());
    }

    public function testMetaSchemaFixes(): void
    {
        $s = new SchemaStorage();
        $s->addSchema(DraftIdentifiers::DRAFT_3);
        $s->addSchema(DraftIdentifiers::DRAFT_4);
        $draft_03 = $s->getSchema(DraftIdentifiers::DRAFT_3);
        $draft_04 = $s->getSchema(DraftIdentifiers::DRAFT_4);

        $this->assertEquals('uri-reference', $draft_03->properties->id->format);
        $this->assertEquals('uri-reference', $draft_03->properties->{'$ref'}->format);
        $this->assertEquals('uri-reference', $draft_04->properties->id->format);
    }

    public function testMetaSchemaFixesApplyWhenRetrievedWithoutEmptyFragment(): void
    {
        $s = new SchemaStorage();
        $draft_03 = $s->getSchema(DraftIdentifiers::DRAFT_3()->withoutFragment());
        $draft_04 = $s->getSchema(DraftIdentifiers::DRAFT_4()->withoutFragment());

        $this->assertEquals('uri-reference', $draft_03->properties->id->format);
        $this->assertEquals('uri-reference', $draft_03->properties->{'$ref'}->format);
        $this->assertEquals('uri-reference', $draft_04->properties->id->format);
    }

    /**
     * @dataProvider metaSchemaIdProvider
     */
    public function testUserSchemaWithTheIdOfAMetaSchemaIsNotRequiredToHaveItsProperties(string $id): void
    {
        $schema = json_decode(sprintf('{"id": "%s", "type": "object", "properties": {"name": {"type": "string"}}}', $id));
        $value = json_decode('{"name": 5}');

        $validator = new Validator();
        $validator->validate($value, $schema);

        $this->assertCount(1, $validator->getErrors());
        $this->assertSame('/name', $validator->getErrors()[0]['pointer']);
    }

    public function metaSchemaIdProvider(): \Generator
    {
        yield 'Draft 3' => [DraftIdentifiers::DRAFT_3];
        yield 'Draft 3 without the empty fragment' => [DraftIdentifiers::DRAFT_3()->withoutFragment()];
        yield 'Draft 4' => [DraftIdentifiers::DRAFT_4];
        yield 'Draft 4 without the empty fragment' => [DraftIdentifiers::DRAFT_4()->withoutFragment()];
    }

    public function testUriWithAndWithoutEmptyFragmentIdentifyTheSameSchema(): void
    {
        $schema = json_decode('{"$id": "http://example.com/schema.json#", "type": "object"}');
        $uriRetriever = $this->prophesize(\JsonSchema\UriRetrieverInterface::class);
        $uriRetriever->retrieve(\Prophecy\Argument::any())->shouldNotBeCalled();

        $s = new SchemaStorage($uriRetriever->reveal());
        $s->addSchema('http://example.com/schema.json#', $schema);

        $this->assertSame($schema, $s->getSchema('http://example.com/schema.json'));
        $this->assertSame($schema, $s->getSchema('http://example.com/schema.json#'));
        $this->assertSame($schema, $s->resolveRef('http://example.com/schema.json#'));
    }

    public function testSchemaWithoutIdIsFoundByItsUriWithAndWithoutEmptyFragment(): void
    {
        $schema = json_decode('{"definitions": {"name": {"type": "string"}}}');
        $uriRetriever = $this->prophesize(\JsonSchema\UriRetrieverInterface::class);
        $uriRetriever->retrieve(\Prophecy\Argument::any())->shouldNotBeCalled();

        $s = new SchemaStorage($uriRetriever->reveal());
        $s->addSchema('http://example.com/person.json#', $schema);

        $this->assertSame($schema, $s->getSchema('http://example.com/person.json'));
        $this->assertSame($schema->definitions->name, $s->resolveRef('http://example.com/person.json#/definitions/name'));
    }

    public function testSchemaWithANonStringIdIsAdded(): void
    {
        $schema = json_decode('{"id": {"type": "string"}, "name": {"type": "string"}}');

        $s = new SchemaStorage();
        $s->addSchema('http://example.com/definitions.json', $schema);

        $this->assertSame($schema->id, $s->resolveRef('http://example.com/definitions.json#/id'));
    }

    /**
     * A schema whose id is a meta-schema uri with an empty fragment must resolve "#" to itself,
     * not to the meta-schema shipped with the library.
     */
    public function testRefToRootResolvesToTheProvidedSchemaWhoseIdHasAnEmptyFragment(): void
    {
        $schema = json_decode(<<<'JSON'
{
    "$schema": "http://json-schema.org/draft-07/schema#",
    "$id": "http://json-schema.org/draft-04/schema#",
    "properties": {
        "id": {"type": "string"},
        "definitions": {"additionalProperties": {"$ref": "#"}}
    }
}
JSON
        );
        $value = json_decode('{"definitions": {"Product": {"id": "Product"}}}');

        $validator = new Validator();
        $validator->validate($value, $schema);

        $this->assertTrue($validator->isValid(), print_r($validator->getErrors(), true));
    }

    /**
     * A nested id changes the base uri for everything below it, so a relative id must be
     * resolved against the closest enclosing id rather than against the document uri.
     *
     * @dataProvider nestedIdDocumentUriProvider
     */
    public function testNestedRelativeIdIsResolvedAgainstEnclosingId(string $documentUri): void
    {
        $schema = json_decode(<<<'JSON'
            {
                "id": "http://localhost:1234/sibling_id/base/",
                "definitions": {
                    "foo": {
                        "id": "http://localhost:1234/sibling_id/foo.json",
                        "type": "string"
                    },
                    "base_foo": {
                        "$comment": "this canonical uri is http://localhost:1234/sibling_id/base/foo.json",
                        "id": "foo.json",
                        "type": "number"
                    }
                }
            }
JSON
        , false);

        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema($documentUri, $schema);

        $this->assertEquals(
            $schema->definitions->foo,
            $schemaStorage->getSchema('http://localhost:1234/sibling_id/foo.json')
        );
        $this->assertEquals(
            $schema->definitions->base_foo,
            $schemaStorage->getSchema('http://localhost:1234/sibling_id/base/foo.json')
        );
    }

    public function nestedIdDocumentUriProvider(): \Generator
    {
        yield 'document uri matching the root id' => ['http://localhost:1234/sibling_id/base/'];
        yield 'internal document uri' => [SchemaStorage::INTERNAL_PROVIDED_SCHEMA_URI];
        // a document uri without a path used to make the relative id unresolvable
        yield 'internal document uri without a path' => ['internal://mySchema'];
    }

    /**
     * @dataProvider subschemaRegistrationProvider
     *
     * @param list<string> $expectedUris
     * @param list<string> $unexpectedUris
     */
    public function testSubschemasAreRegisteredUnderTheirCanonicalUri(
        string $schema,
        array $expectedUris,
        array $unexpectedUris
    ): void {
        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('http://example.org/root/', json_decode($schema, false));

        $reflection = new \ReflectionObject($schemaStorage);
        $property = $reflection->getProperty('schemas');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $registered = array_keys($property->getValue($schemaStorage));

        foreach ($expectedUris as $expectedUri) {
            $this->assertContains($expectedUri, $registered);
        }
        foreach ($unexpectedUris as $unexpectedUri) {
            $this->assertNotContains($unexpectedUri, $registered);
        }
    }

    public function subschemaRegistrationProvider(): \Generator
    {
        yield 'a relative id is resolved once, not against itself again' => [
            'schema' => '{"definitions": {"a": {"id": "nested/schema.json", "type": "number",
                "definitions": {"b": {"id": "deep.json", "type": "string"}}}}}',
            'expectedUris' => [
                'http://example.org/root/nested/schema.json',
                'http://example.org/root/nested/deep.json',
            ],
            'unexpectedUris' => ['http://example.org/root/nested/nested/deep.json'],
        ];

        yield 'an id on an array item changes the base uri below it' => [
            'schema' => '{"allOf": [{"id": "sub/", "definitions": {"b": {"id": "b.json", "type": "number"}}}]}',
            'expectedUris' => ['http://example.org/root/sub/b.json'],
            'unexpectedUris' => ['http://example.org/root/b.json'],
        ];

        yield 'an id inside an enum value is not an identifier' => [
            'schema' => '{"enum": [{"wrapper": {"id": "leaked.json", "type": "string"}}]}',
            'expectedUris' => [],
            'unexpectedUris' => ['http://example.org/root/leaked.json'],
        ];

        yield 'an id inside a const value is not an identifier' => [
            'schema' => '{"const": {"wrapper": {"id": "leaked.json", "type": "string"}}}',
            'expectedUris' => [],
            'unexpectedUris' => ['http://example.org/root/leaked.json'],
        ];

        yield 'a subschema named enum is still a subschema' => [
            'schema' => '{"properties": {"enum": {"id": "real.json", "type": "string"}}}',
            'expectedUris' => ['http://example.org/root/real.json'],
            'unexpectedUris' => [],
        ];

        yield 'an id bearing subschema without a type is still registered' => [
            'schema' => '{"$defs": {"baz": {"$id": "baz/", "$defs": {"x": {"$id": "x.json", "type": "string"}}}}}',
            'expectedUris' => ['http://example.org/root/baz/', 'http://example.org/root/baz/x.json'],
            'unexpectedUris' => ['http://example.org/root/x.json'],
        ];

        yield 'a subschema named const is still traversed' => [
            'schema' => '{"properties": {"const": {"definitions": {"x": {"id": "deep.json", "type": "string"}}}}}',
            'expectedUris' => ['http://example.org/root/deep.json'],
            'unexpectedUris' => [],
        ];
    }

    /**
     * A relative root id that is identical to the uri the document is registered under must
     * not be resolved against itself, or every nested id below it is misregistered.
     */
    public function testRelativeRootIdEqualToTheRegistrationUriIsNotResolvedTwice(): void
    {
        $schema = json_decode('{"id": "test/schema", "definitions": {"a": {"id": "deep.json", "type": "string"}}}', false);

        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('test/schema', $schema);

        $reflection = new \ReflectionObject($schemaStorage);
        $property = $reflection->getProperty('schemas');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $registered = array_keys($property->getValue($schemaStorage));

        $this->assertContains('file://' . getcwd() . '/test/deep.json', $registered);
        $this->assertNotContains('file://' . getcwd() . '/test/test/deep.json', $registered);
    }

    public function testNestedIdsAndRefsAlongsideScalarKeywords(): void
    {
        $schema = json_decode('{
            "title": "Product",
            "additionalProperties": false,
            "properties": {
                "code": {"id": "code.json", "allOf": [{"$ref": "text.json"}]},
                "text": {"id": "text.json", "type": "string", "maxLength": 20}
            }
        }');
        $storage = new SchemaStorage();
        $storage->addSchema('http://example.org/root.json', $schema);

        $code = $storage->getSchema('http://example.org/code.json');
        $this->assertSame('http://example.org/text.json#', $code->allOf[0]->{'$ref'});
        $this->assertSame('string', $storage->resolveRef($code->allOf[0]->{'$ref'})->type);
    }

    /**
     * A subschema named after a keyword must be traversed by expandRefs() on the same terms
     * the scanner registers it on, otherwise it is registered with unexpanded references.
     */
    public function testRefsInsideASubschemaNamedAfterAKeywordAreExpanded(): void
    {
        $schema = json_decode(<<<'JSON'
            {
                "definitions": {
                    "enum": {
                        "id": "named.json",
                        "type": "object",
                        "properties": {"p": {"$ref": "#/definitions/target"}}
                    },
                    "target": {"type": "integer"}
                }
            }
JSON
        , false);

        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('http://example.org/root/', $schema);

        $this->assertEquals(
            'http://example.org/root/named.json#/definitions/target',
            $schemaStorage->getSchema('http://example.org/root/named.json')->properties->p->{'$ref'}
        );
    }

    /**
     * A plain-name fragment names a schema without being a JSON pointer into the document.
     *
     * @dataProvider anchorProvider
     */
    public function testRefToAnAnchorResolvesToTheNamedSchema(string $schema, string $ref): void
    {
        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('http://example.org/root.json', json_decode($schema, false));

        $this->assertSame('integer', $schemaStorage->resolveRef($ref)->type);
    }

    public function anchorProvider(): \Generator
    {
        yield 'draft-04 fragment-only id' => [
            '{"definitions": {"A": {"id": "#foo", "type": "integer"}}}',
            'http://example.org/root.json#foo',
        ];
        yield 'draft-06 fragment-only $id below a base uri change' => [
            '{"definitions": {"A": {"$id": "nested.json", "definitions": {"B": {"$id": "#foo", "type": "integer"}}}}}',
            'http://example.org/nested.json#foo',
        ];
        yield 'draft 2019-09 $anchor resolved against the $id beside it' => [
            '{"$defs": {"A": {"$id": "child.json", "$anchor": "foo", "type": "integer"}}}',
            'http://example.org/child.json#foo',
        ];
    }

    public function testFragmentOnlyIdDoesNotChangeTheBaseUri(): void
    {
        $schema = json_decode('{"definitions": {"A": {"$id": "#foo", "properties": {"p": {"$ref": "#/definitions/B"}}}, "B": {}}}', false);

        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('http://example.org/root.json', $schema);

        $this->assertEquals('http://example.org/root.json#/definitions/B', $schema->definitions->A->properties->p->{'$ref'});
    }

    public function testRefToAnUnknownAnchorIsUnresolvable(): void
    {
        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('http://example.org/root.json', json_decode('{"definitions": {"A": {"$id": "#foo"}}}', false));

        $this->expectException(UnresolvableJsonPointerException::class);
        $schemaStorage->resolveRef('http://example.org/root.json#bar');
    }

    /**
     * Up to draft-07 a $ref makes its siblings ignored, an $id among them, while from draft
     * 2019-09 on the $ref is resolved against the $id next to it.
     *
     * @dataProvider refBesideIdProvider
     */
    public function testRefBesideAnIdIsResolvedPerDialect(string $dialect, string $expectedRef): void
    {
        $schema = json_decode(sprintf('{"$schema": "%s", "allOf": [{"$id": "sub/", "$ref": "target.json"}]}', $dialect), false);

        $schemaStorage = new SchemaStorage();
        $schemaStorage->addSchema('http://example.org/root/', $schema);

        $this->assertEquals($expectedRef, $schema->allOf[0]->{'$ref'});
    }

    public function refBesideIdProvider(): \Generator
    {
        yield 'draft-07' => [DraftIdentifiers::DRAFT_7, 'http://example.org/root/target.json#'];
        yield 'draft 2019-09' => [DraftIdentifiers::DRAFT_2019_09, 'http://example.org/root/sub/target.json#'];
    }

    public function testNoDoubleResolve(): void
    {
        $schemaOne = json_decode('{"id": "test/schema", "$ref": "../test2/schema2"}');

        $uriRetriever = $this->prophesize(\JsonSchema\UriRetrieverInterface::class);
        $uriRetriever->retrieve('test/schema')->willReturn($schemaOne)->shouldBeCalled();

        $s = new SchemaStorage($uriRetriever->reveal());
        $s->addSchema('test/schema');

        $r = new \ReflectionObject($s);
        $p = $r->getProperty('schemas');
        if (PHP_VERSION_ID < 80100) {
            $p->setAccessible(true);
        }
        $schemas = $p->getValue($s);

        $this->assertEquals(
            'file://' . getcwd() . '/test2/schema2#',
            $schemas['test/schema']->{'$ref'}
        );
    }
}
