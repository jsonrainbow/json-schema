<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Constraints\Draft2020;

use Generator;
use JsonSchema\Constraints\Constraint;
use JsonSchema\Constraints\Drafts\Draft2020\FormatConstraint;
use JsonSchema\Constraints\Factory;
use JsonSchema\Tests\Constraints\VeryBaseTestCase;

class FormatConstraintTest extends VeryBaseTestCase
{
    /**
     * @dataProvider getCheckModes
     */
    public function testFormatIsAssertedOnlyWhenEnabled(int $checkMode, bool $expectedValid): void
    {
        $validator = new FormatConstraint(new Factory(null, null, $checkMode));
        $schema = new \stdClass();
        $schema->format = 'date';
        $value = 'not a date';

        $validator->check($value, $schema);

        $this->assertSame($expectedValid, $validator->isValid());
    }

    /**
     * @dataProvider getInvalidFormats
     */
    public function testInvalidFormat($string, $format): void
    {
        $validator = new FormatConstraint(new Factory(null, null, Constraint::CHECK_MODE_FORMAT_ASSERTION));
        $schema = new \stdClass();
        $schema->format = $format;

        $validator->check($string, $schema);
        $this->assertCount(1, $validator->getErrors(), 'Expected 1 error');
    }

    /**
     * @dataProvider getValidFormats
     */
    public function testValidFormat($string, $format): void
    {
        $validator = new FormatConstraint(new Factory(null, null, Constraint::CHECK_MODE_FORMAT_ASSERTION));
        $schema = new \stdClass();
        $schema->format = $format;

        $validator->check($string, $schema);

        $this->assertTrue($validator->isValid());
    }

    public function getCheckModes(): Generator
    {
        yield 'Format is an annotation by default' => [Constraint::CHECK_MODE_NORMAL, true];
        yield 'Format is asserted when enabled' => [Constraint::CHECK_MODE_NORMAL | Constraint::CHECK_MODE_FORMAT_ASSERTION, false];
        yield 'Disabling format takes precedence over enabling format assertion' => [Constraint::CHECK_MODE_NORMAL | Constraint::CHECK_MODE_FORMAT_ASSERTION | Constraint::CHECK_MODE_DISABLE_FORMAT, true];
    }

    public function getInvalidFormats(): Generator
    {
        yield 'Date-time format with value containing null byte' => ["2020-01-01T12:34:56\x00", 'date-time'];
        yield 'Date format with value containing null byte' => ["2020-01-01\x00", 'date'];
        yield 'Time format with value containing null byte' => ["13:37:00\x00", 'time'];
        yield 'UUID format with trailing new line' => ["2eb8aa08-aa98-11ea-b4aa-73b441d16380\n", 'uuid'];
        yield 'URI template format with trailing new line' => ["http://example.com/{term}\n", 'uri-template'];
        yield 'IRI format with trailing new line' => ["http://例え.jp/π\n", 'iri'];
        yield 'IRI format with relative reference' => ['/π', 'iri'];
        yield 'IRI reference format with lone percent sign' => ['/π%', 'iri-reference'];
        yield 'IRI format with IPvFuture literal without address' => ['http://[v1.]/', 'iri'];
        yield 'IDN e-mail format with trailing dot in the domain' => ['δοκιμή@example.com.', 'idn-email'];
        yield 'IDN e-mail format with consecutive dots in the local part' => ['a..b@example.com', 'idn-email'];
        yield 'IDN e-mail format with local part exceeding 64 octets' => [str_repeat('a', 65) . '@example.com', 'idn-email'];
        yield 'Relative JSON pointer format with leading zero' => ['01/a', 'relative-json-pointer'];
        yield 'Relative JSON pointer format with negative prefix' => ['-1/foo', 'relative-json-pointer'];
        yield 'Relative JSON pointer format with octothorpe followed by a JSON pointer' => ['1#/foo', 'relative-json-pointer'];
        yield 'Relative JSON pointer format with invalid escape' => ['0/~2', 'relative-json-pointer'];
        yield 'Relative JSON pointer format with trailing new line' => ["1\n", 'relative-json-pointer'];
    }

    public function getValidFormats(): Generator
    {
        yield 'Date-time format with value containing high-precision fractional seconds' => ['2020-01-01T12:00:02.0000001Z', 'date-time'];
        yield 'UUID format' => ['2eb8aa08-aa98-11ea-b4aa-73b441d16380', 'uuid'];
        yield 'URI template format with non-Latin literal' => ['http://例え.jp/π/{term}', 'uri-template'];
        yield 'IRI format with non-Latin characters' => ['http://例え.jp/π?q=日本#frag', 'iri'];
        yield 'IRI reference format with long path' => ['/' . str_repeat('π', 100000), 'iri-reference'];
        yield 'IRI format with IPvFuture literal' => ['http://[v1.fe:a]/π', 'iri'];
        yield 'IRI reference format with IPvFuture literal' => ['//[V1.fe]/p', 'iri-reference'];
        yield 'IDN e-mail format' => ['실례@실례.테스트', 'idn-email'];
        yield 'IDN e-mail format with quoted local part' => ['"a b"@example.com', 'idn-email'];
        yield 'Relative JSON pointer format' => ['2/0/baz/1/zip', 'relative-json-pointer'];
        yield 'Relative JSON pointer format with octothorpe' => ['0#', 'relative-json-pointer'];
        yield 'Relative JSON pointer format with multi-digit prefix only' => ['100', 'relative-json-pointer'];
    }
}
