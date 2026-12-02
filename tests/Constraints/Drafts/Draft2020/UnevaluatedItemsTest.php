<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Constraints\Drafts\Draft2020;

use JsonSchema\Constraints\Constraint;
use JsonSchema\DraftIdentifiers;
use JsonSchema\Tests\Constraints\BaseTestCase;

class UnevaluatedItemsTest extends BaseTestCase
{
    /** @var string */
    protected $schemaSpec = DraftIdentifiers::DRAFT_2020_12;

    public function getInvalidTests(): \Generator
    {
        yield 'an item not evaluated by prefixItems is not allowed' => [
            '["foo",42]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"type":"string"}],
                "unevaluatedItems":false
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];

        yield 'an item not evaluated by prefixItems or anyOf is not allowed' => [
            '["foo","bar",42]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"const":"foo"}],
                "anyOf":[{"prefixItems":[true,{"const":"bar"}]}],
                "unevaluatedItems":false
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];

        yield 'an unevaluated item must match the unevaluatedItems schema' => [
            '["foo",42]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"type":"string"}],
                "unevaluatedItems":{"type":"string"}
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];

        yield 'an item evaluated only by a failing anyOf branch is not allowed' => [
            '[1]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "unevaluatedItems":false,
                "anyOf":[
                    {"unevaluatedItems":{"type":"string"}},
                    true
                ]
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];
        yield 'an item not matching contains is not allowed' => [
            '["foo",42,"bar"]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "contains":{"type":"string"},
                "unevaluatedItems":false
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];
    }

    public function getValidTests(): \Generator
    {
        yield 'items evaluated by prefixItems, allOf and then are allowed' => [
            '["foo","bar","then"]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"const":"foo"}],
                "allOf":[{"prefixItems":[true,{"const":"bar"}]}],
                "if":{"prefixItems":[true,true]},
                "then":{"prefixItems":[true,true,{"const":"then"}]},
                "unevaluatedItems":false
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];

        yield 'items evaluated by items after prefixItems are allowed' => [
            '["foo",42,true]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"type":"string"}],
                "items":true,
                "unevaluatedItems":false
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];

        yield 'unevaluated items matching the unevaluatedItems schema are allowed' => [
            '["foo","bar"]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"type":"string"}],
                "unevaluatedItems":{"type":"string"}
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];

        yield 'items evaluated by a nested unevaluatedItems are allowed' => [
            '["foo"]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "unevaluatedItems":false,
                "allOf":[{"unevaluatedItems":{"type":"string"}}]
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];
        yield 'items matching contains are allowed even when they are not a prefix' => [
            '[42,"foo","bar"]',
            <<<'JSON'
            {
                "$schema":"https://json-schema.org/draft/2020-12/schema",
                "type":"array",
                "prefixItems":[{"type":"integer"}],
                "contains":{"type":"string"},
                "unevaluatedItems":false
            }
JSON
            ,
            Constraint::CHECK_MODE_STRICT,
        ];
    }
}
