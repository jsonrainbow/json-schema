<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Constraints;

use JsonSchema\DraftIdentifiers;

class ConstTest extends BaseTestCase
{
    /** @var string */
    protected $schemaSpec = DraftIdentifiers::DRAFT_6;
    /** @var bool */
    protected $validateSchema = true;

    public function getInvalidTests(): \Generator
    {
        yield 'Object with inner string value' => [
            '{"value":"foo"}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"string","const":"bar"}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Object with inner integer value' => [
            '{"value":5}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"integer","const":6}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Object with inner boolean value' => [
            '{"value":false}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"boolean","const":true}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Object with inner numerical string value' => [
                '{
                    "value": {
                        "foo": "12"
                    }
                }',
                '{
                    "type": "object",
                    "properties": {
                        "value": {
                            "type": "any", 
                            "const": {
                                "foo": 12
                            }
                        }
                    }
                }'
            ];
        yield 'Integer does not match another integer that is equal as float' => [
            'input' => (string) PHP_INT_MAX,
            'schema' => sprintf('{"const": %d}', PHP_INT_MAX - 1),
        ];
    }

    public function getValidTests(): \Generator
    {
        yield 'String value' => [
            '{"value":"bar"}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"string","const":"bar"}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Boolean(false) value' => [
            '{"value":false}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"boolean","const":false}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Boolean(true) value' => [
            '{"value":true}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"boolean","const":true}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Integer value' => [
            '{"value":5}',
            '{
              "type":"object",
              "properties":{
                "value":{"type":"integer","const":5}
              },
              "additionalProperties":false
            }'
        ];
        yield 'Object with inner integer value' => [
                '{
                    "value": {
                        "foo": 12
                    }
                }',
                '{
                    "type": "object",
                    "properties": {
                        "value": {
                            "type": "object",
                            "const": {
                                    "foo": 12
                            }
                        }
                    }
                }'
            ];
    }
}
