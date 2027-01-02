<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Constraints\Draft2020;

use JsonSchema\Constraints\Constraint;
use JsonSchema\DraftIdentifiers;
use JsonSchema\Exception\ValidationException;
use JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

class PropertyNamesTest extends TestCase
{
    /**
     * @dataProvider numericPropertyNameProvider
     */
    public function testNumericPropertyNamesAreValidatedAsStrings(string $propertyNames, string $input, bool $expectedValid): void
    {
        $schema = json_decode(sprintf('{"$schema": "%s", "propertyNames": %s}', DraftIdentifiers::DRAFT_2020_12, $propertyNames), false);
        $value = json_decode($input, false);

        $validator = new Validator();
        $validator->validate($value, $schema, Constraint::CHECK_MODE_STRICT);

        self::assertSame($expectedValid, $validator->isValid(), print_r($validator->getErrors(), true));
    }

    public function testAnySchemaIsAppliedToThePropertyNames(): void
    {
        $propertyNames = '{"minLength": 2, "format": "email", "not": {"const": "x@y.cz"}, "allOf": [{"$ref": "#/$defs/lowercase"}]}';
        $definitions = '{"lowercase": {"pattern": "^[a-z@.]+$"}}';
        $checkMode = Constraint::CHECK_MODE_STRICT | Constraint::CHECK_MODE_FORMAT_ASSERTION;

        self::assertSame([], $this->validate($propertyNames, '{"ab@cd.cz": true}', $definitions, $checkMode));
        self::assertSame(
            [
                ['a', 'minLength'],
                ['a', 'emailFormat'],
                ['x@y.cz', 'not'],
                ['AB@cd.cz', 'allOf'],
                ['AB@cd.cz', 'pattern'],
            ],
            array_map(static function (array $error): array {
                return [$error['constraint']['params']['name'], $error['constraint']['params']['violating']];
            }, $this->validate($propertyNames, '{"a": true, "x@y.cz": true, "AB@cd.cz": true}', $definitions, $checkMode))
        );
    }

    public function testFormatIsOnlyAnAnnotationByDefault(): void
    {
        self::assertSame([], $this->validate('{"format": "email"}', '{"a": true}'));
    }

    public function testErrorMessageNamesThePropertyName(): void
    {
        $errors = $this->validate('{"maxLength": 3}', '{"toolong": true}');

        self::assertCount(1, $errors);
        self::assertSame('Property name toolong is invalid', $errors[0]['message']);
        self::assertSame('propertyNames', $errors[0]['constraint']['name']);
        self::assertSame('toolong', $errors[0]['constraint']['params']['name']);
        self::assertSame('maxLength', $errors[0]['constraint']['params']['violating']);
    }

    public function testExceptionNamesThePropertyName(): void
    {
        $schema = json_decode(sprintf('{"$schema": "%s", "propertyNames": {"maxLength": 1}}', DraftIdentifiers::DRAFT_2020_12), false);
        $value = json_decode('{"ab": 1}', false);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Error validating : Property name ab is invalid');

        (new Validator())->validate($value, $schema, Constraint::CHECK_MODE_STRICT | Constraint::CHECK_MODE_EXCEPTIONS);
    }

    public function testRangeKeywordsIgnoreNumericStrings(): void
    {
        $schema = json_decode(sprintf('{"$schema": "%s", "minimum": 10, "maximum": 1, "exclusiveMinimum": 5, "exclusiveMaximum": 5}', DraftIdentifiers::DRAFT_2020_12), false);
        $value = '5';

        $validator = new Validator();
        $validator->validate($value, $schema, Constraint::CHECK_MODE_STRICT);

        self::assertSame([], $validator->getErrors());
    }

    public function numericPropertyNameProvider(): array
    {
        return [
            'false' => ['false', '{"1": true}', false],
            'maxLength, valid' => ['{"maxLength": 3}', '{"123": true}', true],
            'maxLength, invalid' => ['{"maxLength": 3}', '{"1234": true}', false],
            'pattern, valid' => ['{"pattern": "^[0-9]+$"}', '{"42": true}', true],
            'pattern, invalid' => ['{"pattern": "^[a-z]+$"}', '{"42": true}', false],
            'const, valid' => ['{"const": "1"}', '{"1": true}', true],
            'const, invalid' => ['{"const": "1"}', '{"2": true}', false],
            'enum, valid' => ['{"enum": ["1", "2"]}', '{"1": true, "2": true}', true],
            'enum, invalid' => ['{"enum": ["1", "2"]}', '{"3": true}', false],
            'minimum is ignored' => ['{"minimum": 10}', '{"5": true}', true],
            'maximum is ignored' => ['{"maximum": 1}', '{"5": true}', true],
            'exclusiveMinimum is ignored' => ['{"exclusiveMinimum": 5}', '{"5": true}', true],
            'exclusiveMaximum is ignored' => ['{"exclusiveMaximum": 5}', '{"5": true}', true],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function validate(string $propertyNames, string $input, string $definitions = '{}', int $checkMode = Constraint::CHECK_MODE_STRICT): array
    {
        $schema = json_decode(sprintf('{"$schema": "%s", "propertyNames": %s, "$defs": %s}', DraftIdentifiers::DRAFT_2020_12, $propertyNames, $definitions), false);
        $value = json_decode($input, false);

        $validator = new Validator();
        $validator->validate($value, $schema, $checkMode);

        return $validator->getErrors();
    }
}
