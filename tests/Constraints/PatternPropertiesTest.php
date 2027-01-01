<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Constraints;

class PatternPropertiesTest extends BaseTestCase
{
    /** @var bool */
    protected $validateSchema = true;

    public function getInvalidTests(): \Generator
    {
        yield 'Additional property numerically equal to a matching one' => [
            '{"10": 1, "1e1": 1}',
            '{
                "type": "object",
                "patternProperties": {"^10$": {"type": "integer"}},
                "additionalProperties": false
            }',
        ];
        yield 'Additional property numerically equal to a matching one fails its own schema' => [
            '{"10": 1, "1e1": 1}',
            '{
                "type": "object",
                "patternProperties": {"^10$": {"type": "integer"}},
                "additionalProperties": {"type": "string"}
            }',
        ];
        yield 'matches pattern but invalid schema for object' => [
            json_encode([
                'someobject' => [
                    'foobar' => 'foo',
                    'barfoo' => 'bar',
                ]
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^someobject$' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'barfoo' => [
                                'type' => 'string',
                            ],
                        ]
                    ]
                ]
            ])
        ];
        yield 'Does not match pattern' => [
            json_encode([
                    'regex_us' => false,
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^[a-z]+_(jp|de)$' => [
                        'type' => ['boolean']
                    ]
                ],
                'additionalProperties' => false
            ])
        ];
        yield 'Does not match pattern with unicode' => [
            json_encode([
                '猡猡獛' => false,
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^[\\x{0080}-\\x{006FFF}]+$' => [
                        'type' => ['boolean']
                    ]
                ],
                'additionalProperties' => false
            ])
        ];
        yield 'An invalid regular expression pattern' => [
            json_encode([
                    'regex_us' => false,
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^[a-z+_jp|de)$' => [
                        'type' => ['boolean']
                    ]
                ],
                'additionalProperties' => false
            ])
        ];
        yield 'ECMA 262 \d does not match a non-ASCII digit in a property name' => [
            json_encode([
                '৪২' => 'foo',
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^\\d+$' => [
                        'type' => 'string'
                    ]
                ],
                'additionalProperties' => false
            ])
        ];
        yield 'Additional property fails its own schema' => [
            '{"name":"example","sku-1":1,"sku-2":2,"enabled":42}',
            '{
                "type":"object",
                "properties":{"name":{"type":"string"}},
                "patternProperties":{"^sku-":{"type":"integer"}},
                "additionalProperties":{"type":"boolean"}
            }',
        ];
    }

    public function getValidTests(): \Generator
    {
        yield 'Declared, matching and additional properties' => [
            '{"name":"example","sku-1":1,"sku-2":2,"enabled":true}',
            '{
                "type":"object",
                "properties":{"name":{"type":"string"}},
                "patternProperties":{"^sku-":{"type":"integer"}},
                "additionalProperties":{"type":"boolean"}
            }',
        ];
        yield 'validates pattern schema' => [
            json_encode([
                'someobject' => [
                    'foobar' => 'foo',
                    'barfoo' => 'bar',
                ],
                'someotherobject' => [
                    'foobar' => 1234,
                ],
                '/products' => [
                    'get' => []
                ],
                '#products' => [
                    'get' => []
                ],
                '+products' => [
                    'get' => []
                ],
                '~products' => [
                    'get' => []
                ],
                '*products' => [
                    'get' => []
                ],
                '%products' => [
                    'get' => []
                ]
            ]),
            json_encode([
                'type' => 'object',
                'additionalProperties' => false,
                'patternProperties' => [
                    '^someobject$' => [
                        'type' => 'object',
                        'properties' => [
                            'foobar' => ['type' => 'string'],
                            'barfoo' => ['type' => 'string'],
                        ],
                    ],
                    '^someotherobject$' => [
                        'type' => 'object',
                        'properties' => [
                            'foobar' => ['type' => 'number'],
                        ],
                    ],
                    '^/' => [
                        'type' => 'object',
                        'properties' => [
                            'get' => ['type' => 'array']
                        ]
                    ],
                    '^#' => [
                        'type' => 'object',
                        'properties' => [
                            'get' => ['type' => 'array']
                        ]
                    ],
                    '^\+' => [
                        'type' => 'object',
                        'properties' => [
                            'get' => ['type' => 'array']
                        ]
                    ],
                    '^~' => [
                        'type' => 'object',
                        'properties' => [
                            'get' => ['type' => 'array']
                        ]
                    ],
                    '^\*' => [
                        'type' => 'object',
                        'properties' => [
                            'get' => ['type' => 'array']
                        ]
                    ],
                    '^%' => [
                        'type' => 'object',
                        'properties' => [
                            'get' => ['type' => 'array']
                        ]
                    ]
                ]
            ])
        ];
        yield [
            json_encode([
                    'foobar' => true,
                    'regex_us' => 'foo',
                    'regex_de' => 1234
            ]),
            json_encode([
                    'type' => 'object',
                    'properties' => [
                        'foobar' => ['type' => 'boolean']
                    ],
                    'patternProperties' => [
                        '^[a-z]+_(us|de)$' => [
                            'type' => ['string', 'integer']
                        ]
                    ],
                    'additionalProperties' => false
            ])
        ];
        yield 'Does match pattern with unicode' => [
            json_encode([
                'ðæſ' => 'unicode',
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^[\\x{0080}-\\x{10FFFF}]+$' => [
                        'type' => ['string']
                    ]
                ],
                'additionalProperties' => false
            ])
        ];
        yield 'ECMA 262 \d matches an ASCII digit in a property name' => [
            json_encode([
                '42' => 'foo',
            ]),
            json_encode([
                'type' => 'object',
                'patternProperties' => [
                    '^\\d+$' => [
                        'type' => 'string'
                    ]
                ],
                'additionalProperties' => false
            ])
        ];
    }

    public function getValidForAssocTests(): \Generator
    {
        // First yield all the regular valid tests
        yield from $this->getValidTests();

        // OpenAPI-like scenario with numeric keys (HTTP status codes)
        // When JSON is decoded with associative=true, numeric keys become integers
        yield 'validates OpenAPI responses with numeric status codes using assoc arrays' => [
            json_encode([
                'responses' => [
                    '200' => [
                        'description' => 'OK'
                    ],
                    '404' => [
                        'description' => 'Not Found'
                    ]
                ]
            ]),
            json_encode([
                'type' => 'object',
                'properties' => [
                    'responses' => [
                        'type' => 'object',
                        'patternProperties' => [
                            '^[0-9]+$' => [
                                'type' => 'object',
                                'properties' => [
                                    'description' => ['type' => 'string']
                                ]
                            ]
                        ]
                    ]
                ]
            ])
        ];
    }
}
