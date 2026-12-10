<?php

declare(strict_types=1);

namespace JsonSchema\Tests;

use CallbackFilterIterator;
use FilesystemIterator;
use Generator;
use JsonSchema\Constraints\Constraint;
use JsonSchema\Constraints\Factory;
use JsonSchema\DraftIdentifiers;
use JsonSchema\SchemaStorage;
use JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use stdClass;
use UnexpectedValueException;

class JsonSchemaTestSuiteTest extends TestCase
{
    private const TEST_DIR = __DIR__ . '/../vendor/json-schema/json-schema-test-suite/validation/tests';

    /**
     * Dialects under test, mapped to the release numbers used by the suite's `compatibility` field
     */
    private const DIALECTS = [
        'draft3' => 3,
        'draft4' => 4,
        'draft6' => 6,
        'draft7' => 7,
        'draft2019-09' => 2019,
    ];

    /**
     * @dataProvider casesDataProvider
     *
     * @param stdClass|bool                $schema
     * @param mixed                        $data
     * @param array<string, stdClass|bool> $externalSchemas
     *
     * @phpstan-param int-mask-of<Constraint::CHECK_MODE_*> $checkMode
     */
    public function testTestCaseValidatesCorrectly(
        string $testCaseDescription,
        string $testDescription,
        $schema,
        $data,
        array $externalSchemas,
        int $checkMode,
        DraftIdentifiers $draft,
        bool $expectedValidationResult
    ): void {
        $schemaStorage = new SchemaStorage();
        $id = is_object($schema) && property_exists($schema, 'id') ? $schema->id : SchemaStorage::INTERNAL_PROVIDED_SCHEMA_URI;
        $schemaStorage->addSchema($id, $schema);
        foreach ($externalSchemas as $uri => $externalSchema) {
            $schemaStorage->addSchema($uri, $externalSchema);
        }
        $factory = new Factory($schemaStorage);
        $factory->setDefaultDialect($draft->getValue());
        $validator = new Validator($factory);

        $validator->validate($data, $schema, $checkMode);

        self::assertEquals(
            $expectedValidationResult,
            count($validator->getErrors()) === 0,
            $expectedValidationResult ? print_r($validator->getErrors(), true) : 'Validator returned valid but the testcase indicates it is invalid'
        );
    }

    /**
     * Guards against a silently empty suite, e.g. after an upstream layout change
     */
    public function testTestSuiteYieldsCases(): void
    {
        self::assertDirectoryExists(self::TEST_DIR, 'The JSON Schema Test Suite is missing, run composer install');

        $yieldedDialects = [];
        foreach ($this->casesDataProvider() as $case) {
            $yieldedDialects[$case['draft']->getValue()] = true;
        }

        foreach (array_keys(self::DIALECTS) as $dialect) {
            self::assertArrayHasKey(
                DraftIdentifiers::fromConstraintName($dialect)->getValue(),
                $yieldedDialects,
                sprintf('The JSON Schema Test Suite yields no cases for %s', $dialect)
            );
        }
    }

    public function casesDataProvider(): Generator
    {
        $testDir = realpath(self::TEST_DIR);
        if ($testDir === false) {
            return;
        }

        $files = new CallbackFilterIterator(
            new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS)
            ),
            static function (SplFileInfo $file) use ($testDir): bool {
                $relativePath = self::relativePath($testDir, $file);

                return $file->isFile()
                    && strtolower($file->getExtension()) === 'json'
                    && strpos($relativePath, 'proposals/') !== 0;
            }
        );
        $files = iterator_to_array($files, false);
        usort($files, static function (SplFileInfo $a, SplFileInfo $b): int {
            return strcmp($a->getPathname(), $b->getPathname());
        });

        foreach (self::DIALECTS as $dialect => $release) {
            $draft = DraftIdentifiers::fromConstraintName($dialect);

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                $relativePath = self::relativePath($testDir, $file);
                // Decode per dialect, the schemas get the dialect's $schema inserted
                $json = file_get_contents($file->getPathname());
                if ($json === false) {
                    throw new UnexpectedValueException(sprintf('Unable to read "%s"', $file->getPathname()));
                }
                $contents = json_decode($json, false);

                foreach ($contents->tests as $testCase) {
                    if (!self::isCompatible($testCase->compatibility ?? null, $release)) {
                        continue;
                    }

                    $schema = self::withDialect($testCase->schema, $draft);
                    $externalSchemas = array_map(
                        static function ($externalSchema) use ($draft) {
                            return self::withDialect($externalSchema, $draft);
                        },
                        (array) ($testCase->externalSchemas ?? [])
                    );

                    foreach ($testCase->tests as $test) {
                        $name = sprintf(
                            '[%s/%s]: %s: %s is expected to be %s',
                            $dialect,
                            $relativePath,
                            $testCase->description,
                            $test->description,
                            $test->valid ? 'valid' : 'invalid'
                        );

                        if ($this->shouldNotYieldTest($name)) {
                            continue;
                        }

                        yield $name => [
                            'testCaseDescription' => $testCase->description,
                            'testDescription' => $test->description,
                            'schema' => $schema,
                            'data' => $test->data,
                            'externalSchemas' => $externalSchemas,
                            'checkMode' => $this->getCheckMode($dialect, $testCase->tags ?? []),
                            'draft' => $draft,
                            'expectedValidationResult' => $test->valid,
                        ];
                    }
                }
            }
        }
    }

    private static function relativePath(string $testDir, SplFileInfo $file): string
    {
        return str_replace('\\', '/', substr($file->getPathname(), strlen($testDir) + 1));
    }

    /**
     * Matches the suite's `compatibility` field against a release, as described in validation/README.md
     */
    private static function isCompatible(?string $compatibility, int $release): bool
    {
        if ($compatibility === null) {
            return true;
        }

        $isCompatible = true;
        foreach (explode(',', $compatibility) as $constraint) {
            if (!preg_match('/^(<=|=)?(\d+)$/', trim($constraint), $matches)) {
                throw new UnexpectedValueException(sprintf('Unsupported compatibility constraint "%s"', $constraint));
            }
            $version = (int) $matches[2];

            switch ($matches[1]) {
                case '<=':
                    $isCompatible = $release <= $version;
                    break;
                case '=':
                    $isCompatible = $release === $version;
                    break;
                default:
                    $isCompatible = $release >= $version;
            }

            if ($release <= $version) {
                break;
            }
        }

        return $isCompatible;
    }

    /**
     * The suite's schemas carry no $schema, the dialect under test has to be inserted.
     * SchemaStorage reads the dialect from $schema only, setting the default dialect alone isn't enough.
     *
     * @param mixed $schema
     *
     * @return mixed
     */
    private static function withDialect($schema, DraftIdentifiers $draft)
    {
        if (!is_object($schema) || property_exists($schema, '$schema')) {
            return $schema;
        }

        return (object) array_merge(['$schema' => $draft->getValue()], get_object_vars($schema));
    }

    private function shouldNotYieldTest(string $name): bool
    {
        $skip = [
            // Draft 2019-09 $recursiveRef and $vocabulary aren't supported
            '[draft2019-09/recursiveRef.json]: $recursiveRef without $recursiveAnchor works like $ref: recursive mismatch is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef without using nesting: integer does not match as a property value is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef without using nesting: two levels, no match is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef with $recursiveAnchor: false works like $ref: integer does not match as a property value is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef with $recursiveAnchor: false works like $ref: two levels, integer does not match as a property value is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef with no $recursiveAnchor works like $ref: integer does not match as a property value is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef with no $recursiveAnchor works like $ref: two levels, integer does not match as a property value is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef with no $recursiveAnchor in the initial target schema resource: leaf node does not match: recursion uses the inner schema is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: $recursiveRef with no $recursiveAnchor in the outer schema resource: leaf node does not match: recursion only uses inner schema is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: multiple dynamic paths to the $recursiveRef keyword: recurse to integerNode - floats are not allowed is expected to be invalid',
            '[draft2019-09/recursiveRef.json]: dynamic $recursiveRef destination (not predictable at schema compile time): integer node is expected to be invalid',
            '[draft2019-09/unevaluatedItems.json]: unevaluatedItems with $recursiveRef: with no unevaluated items is expected to be valid',
            '[draft2019-09/unevaluatedProperties.json]: unevaluatedProperties with $recursiveRef: with no unevaluated properties is expected to be valid',
            '[draft2019-09/vocabulary.json]: schema that uses custom metaschema with no validation vocabulary (recursive anchor): applicator vocabulary still works is expected to be invalid',
            '[draft2019-09/vocabulary.json]: schema that uses custom metaschema with no validation vocabulary (recursive anchor): no validation: valid number is expected to be valid',
            '[draft2019-09/vocabulary.json]: schema that uses custom metaschema with no validation vocabulary (recursive anchor): no validation: invalid number, but it still validates is expected to be valid',
            '[draft2019-09/vocabulary.json]: ignore unrecognized optional vocabulary: string value is expected to be invalid',
            '[draft2019-09/vocabulary.json]: ignore unrecognized optional vocabulary: number value is expected to be valid',
            // RFC 3986 reference resolution: dot segments and network-path references in $ref aren't resolved
            '[draft4/id-legacy.json]: $ref ending in a parent directory segment (id): a string is valid is expected to be valid',
            '[draft4/id-legacy.json]: $ref ending in a parent directory segment (id): a non-string is invalid is expected to be invalid',
            '[draft4/id-legacy.json]: $ref ending in a current directory segment (id): a string is valid is expected to be valid',
            '[draft4/id-legacy.json]: $ref ending in a current directory segment (id): a non-string is invalid is expected to be invalid',
            '[draft4/id-legacy.json]: $ref with a network-path reference (id): a string is valid is expected to be valid',
            '[draft4/id-legacy.json]: $ref with a network-path reference (id): a non-string is invalid is expected to be invalid',
            '[draft6/id-legacy.json]: $ref ending in a parent directory segment: a string is valid is expected to be valid',
            '[draft6/id-legacy.json]: $ref ending in a parent directory segment: a non-string is invalid is expected to be invalid',
            '[draft6/id-legacy.json]: $ref ending in a current directory segment: a string is valid is expected to be valid',
            '[draft6/id-legacy.json]: $ref ending in a current directory segment: a non-string is invalid is expected to be invalid',
            '[draft6/id-legacy.json]: $ref with a network-path reference: a string is valid is expected to be valid',
            '[draft6/id-legacy.json]: $ref with a network-path reference: a non-string is invalid is expected to be invalid',
            '[draft7/id-legacy.json]: $ref ending in a parent directory segment: a string is valid is expected to be valid',
            '[draft7/id-legacy.json]: $ref ending in a parent directory segment: a non-string is invalid is expected to be invalid',
            '[draft7/id-legacy.json]: $ref ending in a current directory segment: a string is valid is expected to be valid',
            '[draft7/id-legacy.json]: $ref ending in a current directory segment: a non-string is invalid is expected to be invalid',
            '[draft7/id-legacy.json]: $ref with a network-path reference: a string is valid is expected to be valid',
            '[draft7/id-legacy.json]: $ref with a network-path reference: a non-string is invalid is expected to be invalid',
            '[draft2019-09/id.json]: $ref ending in a parent directory segment: a string is valid is expected to be valid',
            '[draft2019-09/id.json]: $ref ending in a parent directory segment: a non-string is invalid is expected to be invalid',
            '[draft2019-09/id.json]: $ref ending in a current directory segment: a string is valid is expected to be valid',
            '[draft2019-09/id.json]: $ref ending in a current directory segment: a non-string is invalid is expected to be invalid',
            '[draft2019-09/id.json]: $ref with a network-path reference: a string is valid is expected to be valid',
            '[draft2019-09/id.json]: $ref with a network-path reference: a non-string is invalid is expected to be invalid',
            // Legacy additionalItems still applies when items is a single schema, changing it is a BC break
            '[draft3/items.json]: when items is schema, additionalItems does nothing: invalid with a array of mixed types is expected to be invalid',
            '[draft4/items.json]: when items is schema, additionalItems does nothing: invalid with a array of mixed types is expected to be invalid',
            // Optional: bignum, PHP does not natively support arbitrary-precision integers/floats
            '[draft3/optional/bignum.json]: integer: a bignum is an integer is expected to be valid',
            '[draft3/optional/bignum.json]: integer: a negative bignum is an integer is expected to be valid',
            '[draft3/optional/bignum.json]: maximum integer comparison: just above the maximum is invalid is expected to be invalid',
            '[draft3/optional/bignum.json]: float comparison with high precision (boolean): below the exclusive maximum is valid is expected to be valid',
            '[draft3/optional/bignum.json]: minimum integer comparison: just below the minimum is invalid is expected to be invalid',
            '[draft3/optional/bignum.json]: float comparison with high precision on negative numbers (boolean): above the exclusive minimum is valid is expected to be valid',
            '[draft3/optional/bignum.json]: enum comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft3/optional/bignum.json]: enum comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft3/optional/bignum.json]: uniqueItems comparison with high precision: distinct high-precision decimals are unique is expected to be valid',
            '[draft3/optional/bignum.json]: uniqueItems comparison with high precision: arrays containing distinct decimals are unique is expected to be valid',
            '[draft3/optional/bignum.json]: uniqueItems comparison with high precision: objects containing distinct decimals are unique is expected to be valid',
            '[draft3/optional/bignum.json]: divisibleBy with integers above 2^53: 1e20 is not divisible by 3 is expected to be invalid',
            '[draft4/optional/bignum.json]: integer: a bignum is an integer is expected to be valid',
            '[draft4/optional/bignum.json]: integer: a negative bignum is an integer is expected to be valid',
            '[draft4/optional/bignum.json]: maximum integer comparison: just above the maximum is invalid is expected to be invalid',
            '[draft4/optional/bignum.json]: float comparison with high precision (boolean): below the exclusive maximum is valid is expected to be valid',
            '[draft4/optional/bignum.json]: minimum integer comparison: just below the minimum is invalid is expected to be invalid',
            '[draft4/optional/bignum.json]: float comparison with high precision on negative numbers (boolean): above the exclusive minimum is valid is expected to be valid',
            '[draft4/optional/bignum.json]: enum comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft4/optional/bignum.json]: enum comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft4/optional/bignum.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft4/optional/bignum.json]: uniqueItems comparison with high precision: distinct high-precision decimals are unique is expected to be valid',
            '[draft4/optional/bignum.json]: uniqueItems comparison with high precision: arrays containing distinct decimals are unique is expected to be valid',
            '[draft4/optional/bignum.json]: uniqueItems comparison with high precision: objects containing distinct decimals are unique is expected to be valid',
            '[draft4/optional/bignum.json]: multipleOf with integers above 2^53: 1e20 is not multiple of 3 is expected to be invalid',
            '[draft6/optional/bignum.json]: maximum integer comparison: just above the maximum is invalid is expected to be invalid',
            '[draft6/optional/bignum.json]: float comparison with high precision: below the exclusive maximum is valid is expected to be valid',
            '[draft6/optional/bignum.json]: minimum integer comparison: just below the minimum is invalid is expected to be invalid',
            '[draft6/optional/bignum.json]: float comparison with high precision on negative numbers: above the exclusive minimum is valid is expected to be valid',
            '[draft6/optional/bignum.json]: enum comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft6/optional/bignum.json]: enum comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft6/optional/bignum.json]: const comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft6/optional/bignum.json]: const comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft6/optional/bignum.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft6/optional/bignum.json]: uniqueItems comparison with high precision: distinct high-precision decimals are unique is expected to be valid',
            '[draft6/optional/bignum.json]: uniqueItems comparison with high precision: arrays containing distinct decimals are unique is expected to be valid',
            '[draft6/optional/bignum.json]: uniqueItems comparison with high precision: objects containing distinct decimals are unique is expected to be valid',
            '[draft6/optional/bignum.json]: multipleOf with integers above 2^53: 1e20 is not multiple of 3 is expected to be invalid',
            '[draft7/optional/bignum.json]: maximum integer comparison: just above the maximum is invalid is expected to be invalid',
            '[draft7/optional/bignum.json]: float comparison with high precision: below the exclusive maximum is valid is expected to be valid',
            '[draft7/optional/bignum.json]: minimum integer comparison: just below the minimum is invalid is expected to be invalid',
            '[draft7/optional/bignum.json]: float comparison with high precision on negative numbers: above the exclusive minimum is valid is expected to be valid',
            '[draft7/optional/bignum.json]: enum comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft7/optional/bignum.json]: enum comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft7/optional/bignum.json]: const comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft7/optional/bignum.json]: const comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft7/optional/bignum.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft7/optional/bignum.json]: uniqueItems comparison with high precision: distinct high-precision decimals are unique is expected to be valid',
            '[draft7/optional/bignum.json]: uniqueItems comparison with high precision: arrays containing distinct decimals are unique is expected to be valid',
            '[draft7/optional/bignum.json]: uniqueItems comparison with high precision: objects containing distinct decimals are unique is expected to be valid',
            '[draft7/optional/bignum.json]: multipleOf with integers above 2^53: 1e20 is not multiple of 3 is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: maximum integer comparison: just above the maximum is invalid is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: float comparison with high precision: below the exclusive maximum is valid is expected to be valid',
            '[draft2019-09/optional/bignum.json]: minimum integer comparison: just below the minimum is invalid is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: float comparison with high precision on negative numbers: above the exclusive minimum is valid is expected to be valid',
            '[draft2019-09/optional/bignum.json]: enum comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: enum comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: const comparison with high precision: a slightly smaller decimal is invalid is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: const comparison with high precision: a slightly larger decimal is invalid is expected to be invalid',
            '[draft2019-09/optional/bignum.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft2019-09/optional/bignum.json]: uniqueItems comparison with high precision: distinct high-precision decimals are unique is expected to be valid',
            '[draft2019-09/optional/bignum.json]: uniqueItems comparison with high precision: arrays containing distinct decimals are unique is expected to be valid',
            '[draft2019-09/optional/bignum.json]: uniqueItems comparison with high precision: objects containing distinct decimals are unique is expected to be valid',
            '[draft2019-09/optional/bignum.json]: multipleOf with integers above 2^53: 1e20 is not multiple of 3 is expected to be invalid',
            // Optional: float-overflow, PHP float precision differs from the ECMAScript model
            '[draft4/optional/float-overflow.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft6/optional/float-overflow.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft7/optional/float-overflow.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            '[draft2019-09/optional/float-overflow.json]: all integers are multiples of 0.5, if overflow is handled: valid if optional overflow handling is implemented is expected to be valid',
            // Optional: cross-draft, cross-draft schema resolution ($ref across drafts) is not implemented
            '[draft7/optional/cross-draft.json]: refs to future drafts are processed as future drafts (2019): missing bar is invalid is expected to be invalid',
            '[draft7/optional/cross-draft.json]: refs to future drafts are processed as future drafts (2020): first item not a string is invalid is expected to be invalid',
            '[draft2019-09/optional/cross-draft.json]: refs to future drafts are processed as future drafts (2020): first item not a string is invalid is expected to be invalid',
            '[draft2019-09/optional/cross-draft.json]: refs to historic drafts are processed as historic drafts (7): missing bar is valid is expected to be valid',
            // Optional: ECMA 262 regex validation in format regex is not (yet) implemented
            '[draft3/optional/format-regex.json]: \\a is not an ECMA 262 control escape: when used as a pattern is expected to be invalid',
            '[draft3/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: Python named group (?P<name>...) is not ECMA 262 is expected to be invalid',
            '[draft3/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: Python named backreference (?P=name) is not ECMA 262 is expected to be invalid',
            '[draft3/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: inline comment group (?#...) is not ECMA 262 is expected to be invalid',
            '[draft3/optional/format-regex.json]: global inline flag groups are not valid ECMA 262: a single global inline flag (?i) is expected to be invalid',
            '[draft3/optional/format-regex.json]: global inline flag groups are not valid ECMA 262: multiple global inline flags (?ims) is expected to be invalid',
            '[draft3/optional/format-regex.json]: ECMA 262 lookbehind is valid, including variable width: a variable-width lookbehind (ES2018) is expected to be valid',
            '[draft3/optional/format-regex.json]: ECMA 262 character classes and escapes: an empty character class is valid ECMA 262 is expected to be valid',
            '[draft3/optional/format-regex.json]: ECMA 262 character classes and escapes: a negated empty character class is valid ECMA 262 is expected to be valid',
            '[draft7/optional/format-regex.json]: \\a is not an ECMA 262 control escape: when used as a pattern is expected to be invalid',
            '[draft7/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: Python named group (?P<name>...) is not ECMA 262 is expected to be invalid',
            '[draft7/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: Python named backreference (?P=name) is not ECMA 262 is expected to be invalid',
            '[draft7/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: inline comment group (?#...) is not ECMA 262 is expected to be invalid',
            '[draft7/optional/format-regex.json]: global inline flag groups are not valid ECMA 262: a single global inline flag (?i) is expected to be invalid',
            '[draft7/optional/format-regex.json]: global inline flag groups are not valid ECMA 262: multiple global inline flags (?ims) is expected to be invalid',
            '[draft7/optional/format-regex.json]: ECMA 262 lookbehind is valid, including variable width: a variable-width lookbehind (ES2018) is expected to be valid',
            '[draft7/optional/format-regex.json]: ECMA 262 character classes and escapes: an empty character class is valid ECMA 262 is expected to be valid',
            '[draft7/optional/format-regex.json]: ECMA 262 character classes and escapes: a negated empty character class is valid ECMA 262 is expected to be valid',
            '[draft2019-09/optional/format-regex.json]: \\a is not an ECMA 262 control escape: when used as a pattern is expected to be invalid',
            '[draft2019-09/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: Python named group (?P<name>...) is not ECMA 262 is expected to be invalid',
            '[draft2019-09/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: Python named backreference (?P=name) is not ECMA 262 is expected to be invalid',
            '[draft2019-09/optional/format-regex.json]: Python-specific regular expression syntax is not valid ECMA 262: inline comment group (?#...) is not ECMA 262 is expected to be invalid',
            '[draft2019-09/optional/format-regex.json]: global inline flag groups are not valid ECMA 262: a single global inline flag (?i) is expected to be invalid',
            '[draft2019-09/optional/format-regex.json]: global inline flag groups are not valid ECMA 262: multiple global inline flags (?ims) is expected to be invalid',
            '[draft2019-09/optional/format-regex.json]: ECMA 262 lookbehind is valid, including variable width: a variable-width lookbehind (ES2018) is expected to be valid',
            '[draft2019-09/optional/format-regex.json]: ECMA 262 character classes and escapes: an empty character class is valid ECMA 262 is expected to be valid',
            '[draft2019-09/optional/format-regex.json]: ECMA 262 character classes and escapes: a negated empty character class is valid ECMA 262 is expected to be valid',
            // Optional: $id inside an unknown keyword is not yet ignored
            '[draft6/optional/non-schemas.json]: $id inside an unknown keyword is not a real identifier: type matches second anyOf, which has a real schema in it is expected to be valid',
            '[draft6/optional/non-schemas.json]: $id inside an unknown keyword is not a real identifier: type matches non-schema in third anyOf is expected to be invalid',
            '[draft7/optional/non-schemas.json]: $id inside an unknown keyword is not a real identifier: type matches second anyOf, which has a real schema in it is expected to be valid',
            '[draft7/optional/non-schemas.json]: $id inside an unknown keyword is not a real identifier: type matches non-schema in third anyOf is expected to be invalid',
            '[draft2019-09/optional/non-schemas.json]: $id inside an unknown keyword is not a real identifier ($defs): type matches second anyOf, which has a real schema in it is expected to be valid',
            '[draft2019-09/optional/non-schemas.json]: $id inside an unknown keyword is not a real identifier ($defs): type matches non-schema in third anyOf is expected to be invalid',
            // Format email: not all RFC 5321/5322 rules are implemented
            '[draft3/format-email.json]: validation of e-mail addresses: a quoted string with a space in the local part is valid is expected to be valid',
            '[draft3/format-email.json]: validation of e-mail addresses: a domain that looks like an IPv4 address without brackets is valid is expected to be valid',
            '[draft3/format-email.json]: validation of e-mail addresses: a quoted string containing only a space in the local part is valid is expected to be valid',
            '[draft3/format-email.json]: validation of e-mail addresses: a non-ASCII character in the local part is not valid is expected to be invalid',
            '[draft3/format-email.json]: validation of e-mail addresses: a single-label domain is valid is expected to be valid',
            '[draft4/format-email.json]: validation of e-mail addresses: a quoted string with a space in the local part is valid is expected to be valid',
            '[draft4/format-email.json]: validation of e-mail addresses: a domain that looks like an IPv4 address without brackets is valid is expected to be valid',
            '[draft4/format-email.json]: validation of e-mail addresses: a quoted string containing only a space in the local part is valid is expected to be valid',
            '[draft4/format-email.json]: validation of e-mail addresses: a non-ASCII character in the local part is not valid is expected to be invalid',
            '[draft4/format-email.json]: validation of e-mail addresses: a single-label domain is valid is expected to be valid',
            '[draft6/format-email.json]: validation of e-mail addresses: a quoted string with a space in the local part is valid is expected to be valid',
            '[draft6/format-email.json]: validation of e-mail addresses: a domain that looks like an IPv4 address without brackets is valid is expected to be valid',
            '[draft6/format-email.json]: validation of e-mail addresses: a quoted string containing only a space in the local part is valid is expected to be valid',
            '[draft6/format-email.json]: validation of e-mail addresses: a non-ASCII character in the local part is not valid is expected to be invalid',
            '[draft6/format-email.json]: validation of e-mail addresses: a single-label domain is valid is expected to be valid',
            '[draft7/format-email.json]: validation of e-mail addresses: a quoted string with a space in the local part is valid is expected to be valid',
            '[draft7/format-email.json]: validation of e-mail addresses: a domain that looks like an IPv4 address without brackets is valid is expected to be valid',
            '[draft7/format-email.json]: validation of e-mail addresses: a quoted string containing only a space in the local part is valid is expected to be valid',
            '[draft7/format-email.json]: validation of e-mail addresses: a non-ASCII character in the local part is not valid is expected to be invalid',
            '[draft7/format-email.json]: validation of e-mail addresses: a single-label domain is valid is expected to be valid',
            '[draft2019-09/format-email.json]: validation of e-mail addresses: a quoted string with a space in the local part is valid is expected to be valid',
            '[draft2019-09/format-email.json]: validation of e-mail addresses: a domain that looks like an IPv4 address without brackets is valid is expected to be valid',
            '[draft2019-09/format-email.json]: validation of e-mail addresses: a quoted string containing only a space in the local part is valid is expected to be valid',
            '[draft2019-09/format-email.json]: validation of e-mail addresses: a non-ASCII character in the local part is not valid is expected to be invalid',
            '[draft2019-09/format-email.json]: validation of e-mail addresses: a single-label domain is valid is expected to be valid',
            // Format hostname: overall length and A-label (punycode) validation are not implemented
            '[draft3/format-host-name.json]: validation of host names: exceeds maximum overall length (256) is expected to be invalid',
            '[draft4/format-hostname.json]: validation of host names: exceeds maximum overall length (256) is expected to be invalid',
            '[draft6/format-hostname.json]: validation of host names: exceeds maximum overall length (256) is expected to be invalid',
            '[draft7/format-hostname.json]: validation of host names: exceeds maximum overall length (256) is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: invalid Punycode is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: contains illegal char U+302E Hangul single dot tone mark is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Begins with a Spacing Combining Mark is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Begins with a Nonspacing Mark is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Begins with an Enclosing Mark is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Exceptions that are DISALLOWED, right-to-left chars is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Exceptions that are DISALLOWED, left-to-right chars is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with no preceding \'l\' is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with nothing preceding is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with no following \'l\' is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with nothing following is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Greek KERAIA not followed by Greek is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Greek KERAIA not followed by anything is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERESH not preceded by Hebrew is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERESH not preceded by anything is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERSHAYIM not preceded by Hebrew is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERSHAYIM not preceded by anything is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: KATAKANA MIDDLE DOT with no Hiragana, Katakana, or Han is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: KATAKANA MIDDLE DOT with no other characters is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: Arabic-Indic digits mixed with Extended Arabic-Indic digits is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: ZERO WIDTH JOINER not preceded by Virama is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: ZERO WIDTH JOINER not preceded by anything is expected to be invalid',
            '[draft7/format-hostname.json]: validation of A-label (punycode) host names: contains "--" in the 3rd and 4th position is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of host names: exceeds maximum overall length (256) is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: invalid Punycode is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: contains illegal char U+302E Hangul single dot tone mark is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Begins with a Spacing Combining Mark is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Begins with a Nonspacing Mark is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Begins with an Enclosing Mark is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Exceptions that are DISALLOWED, right-to-left chars is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Exceptions that are DISALLOWED, left-to-right chars is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with no preceding \'l\' is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with nothing preceding is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with no following \'l\' is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: MIDDLE DOT with nothing following is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Greek KERAIA not followed by Greek is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Greek KERAIA not followed by anything is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERESH not preceded by Hebrew is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERESH not preceded by anything is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERSHAYIM not preceded by Hebrew is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Hebrew GERSHAYIM not preceded by anything is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: KATAKANA MIDDLE DOT with no Hiragana, Katakana, or Han is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: KATAKANA MIDDLE DOT with no other characters is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: Arabic-Indic digits mixed with Extended Arabic-Indic digits is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: ZERO WIDTH JOINER not preceded by Virama is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: ZERO WIDTH JOINER not preceded by anything is expected to be invalid',
            '[draft2019-09/format-hostname.json]: validation of A-label (punycode) host names: contains "--" in the 3rd and 4th position is expected to be invalid',
            // Format idn-hostname: IDN hostname format validation is not implemented
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: contains illegal char U+302E Hangul single dot tone mark is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: Exceptions that are DISALLOWED, right-to-left chars is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: Exceptions that are DISALLOWED, left-to-right chars is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with no preceding \'l\' is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with nothing preceding is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with no following \'l\' is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with nothing following is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: KATAKANA MIDDLE DOT with no Hiragana, Katakana, or Han is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: KATAKANA MIDDLE DOT with no other characters is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: ZERO WIDTH JOINER preceded by Virama is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: ZERO WIDTH NON-JOINER preceded by Virama is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: ZERO WIDTH NON-JOINER not preceded by Virama but matches regexp is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: a label of only Arabic-Indic digits is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: Bidi domain name with a digit-first label is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: label starting with a digit before a right-to-left letter is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: left-to-right label containing a right-to-left letter is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: right-to-left label mixing both digit types is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: A-label that decodes to a disallowed code point is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of internationalized host names: A-label that decodes to a Bidi rule violation is invalid is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: ideographic full stop as label separator is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: fullwidth full stop as label separator is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: halfwidth ideographic full stop as label separator is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: trailing dot is expected to be invalid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: label too long if separator ignored (ideographic full stop) is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: label too long if separator ignored (fullwidth full stop) is expected to be valid',
            '[draft7/format-idn-hostname.json]: validation of separators in internationalized host names: label too long if separator ignored (halfwidth ideographic full stop) is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: contains illegal char U+302E Hangul single dot tone mark is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: Exceptions that are DISALLOWED, right-to-left chars is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: Exceptions that are DISALLOWED, left-to-right chars is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with no preceding \'l\' is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with nothing preceding is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with no following \'l\' is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: MIDDLE DOT with nothing following is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: KATAKANA MIDDLE DOT with no Hiragana, Katakana, or Han is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: KATAKANA MIDDLE DOT with no other characters is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: ZERO WIDTH JOINER preceded by Virama is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: ZERO WIDTH NON-JOINER preceded by Virama is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: ZERO WIDTH NON-JOINER not preceded by Virama but matches regexp is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: a label of only Arabic-Indic digits is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: Bidi domain name with a digit-first label is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: label starting with a digit before a right-to-left letter is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: left-to-right label containing a right-to-left letter is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: right-to-left label mixing both digit types is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: A-label that decodes to a disallowed code point is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of internationalized host names: A-label that decodes to a Bidi rule violation is invalid is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: ideographic full stop as label separator is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: fullwidth full stop as label separator is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: halfwidth ideographic full stop as label separator is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: trailing dot is expected to be invalid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: label too long if separator ignored (ideographic full stop) is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: label too long if separator ignored (fullwidth full stop) is expected to be valid',
            '[draft2019-09/format-idn-hostname.json]: validation of separators in internationalized host names: label too long if separator ignored (halfwidth ideographic full stop) is expected to be valid',
            // Format time: -00:00 offset and 15 digit second fractions aren't supported
            '[draft7/format-time.json]: validation of time strings: time with unknown local offset is valid is expected to be valid',
            '[draft7/format-time.json]: validation of time strings: a valid time string with a 15 digit second fraction is expected to be valid',
            '[draft2019-09/format-time.json]: validation of time strings: time with unknown local offset is valid is expected to be valid',
            '[draft2019-09/format-time.json]: validation of time strings: a valid time string with a 15 digit second fraction is expected to be valid',
            // Format uri: not all RFC 3986 rules are implemented
            '[draft3/format-uri.json]: validation of URIs: invalid userinfo is expected to be invalid',
            '[draft3/format-uri.json]: validation of URIs: invalid percent-encoding with non-hex digits is expected to be invalid',
            '[draft3/format-uri.json]: validation of URIs: incomplete percent-encoding triplet is expected to be invalid',
            '[draft3/format-uri.json]: validation of URIs: lone percent sign is invalid is expected to be invalid',
            '[draft3/format-uri.json]: validation of URIs: leading zero in an embedded IPv4 address is invalid is expected to be invalid',
            '[draft3/format-uri.json]: validation of URIs: a trailing newline after a valid URI is invalid is expected to be invalid',
            '[draft4/format-uri.json]: validation of URIs: invalid userinfo is expected to be invalid',
            '[draft4/format-uri.json]: validation of URIs: invalid percent-encoding with non-hex digits is expected to be invalid',
            '[draft4/format-uri.json]: validation of URIs: incomplete percent-encoding triplet is expected to be invalid',
            '[draft4/format-uri.json]: validation of URIs: lone percent sign is invalid is expected to be invalid',
            '[draft4/format-uri.json]: validation of URIs: leading zero in an embedded IPv4 address is invalid is expected to be invalid',
            '[draft4/format-uri.json]: validation of URIs: a trailing newline after a valid URI is invalid is expected to be invalid',
            '[draft6/format-uri.json]: validation of URIs: invalid userinfo is expected to be invalid',
            '[draft6/format-uri.json]: validation of URIs: invalid percent-encoding with non-hex digits is expected to be invalid',
            '[draft6/format-uri.json]: validation of URIs: incomplete percent-encoding triplet is expected to be invalid',
            '[draft6/format-uri.json]: validation of URIs: lone percent sign is invalid is expected to be invalid',
            '[draft6/format-uri.json]: validation of URIs: leading zero in an embedded IPv4 address is invalid is expected to be invalid',
            '[draft6/format-uri.json]: validation of URIs: a trailing newline after a valid URI is invalid is expected to be invalid',
            '[draft7/format-uri.json]: validation of URIs: invalid userinfo is expected to be invalid',
            '[draft7/format-uri.json]: validation of URIs: invalid percent-encoding with non-hex digits is expected to be invalid',
            '[draft7/format-uri.json]: validation of URIs: incomplete percent-encoding triplet is expected to be invalid',
            '[draft7/format-uri.json]: validation of URIs: lone percent sign is invalid is expected to be invalid',
            '[draft7/format-uri.json]: validation of URIs: leading zero in an embedded IPv4 address is invalid is expected to be invalid',
            '[draft7/format-uri.json]: validation of URIs: a trailing newline after a valid URI is invalid is expected to be invalid',
            '[draft2019-09/format-uri.json]: validation of URIs: invalid userinfo is expected to be invalid',
            '[draft2019-09/format-uri.json]: validation of URIs: invalid percent-encoding with non-hex digits is expected to be invalid',
            '[draft2019-09/format-uri.json]: validation of URIs: incomplete percent-encoding triplet is expected to be invalid',
            '[draft2019-09/format-uri.json]: validation of URIs: lone percent sign is invalid is expected to be invalid',
            '[draft2019-09/format-uri.json]: validation of URIs: leading zero in an embedded IPv4 address is invalid is expected to be invalid',
            '[draft2019-09/format-uri.json]: validation of URIs: a trailing newline after a valid URI is invalid is expected to be invalid',
            // Format uri-reference: not all RFC 3986 rules are implemented
            '[draft6/format-uri-reference.json]: validation of URI References: unescaped non US-ASCII characters is expected to be invalid',
            '[draft6/format-uri-reference.json]: validation of URI References: a network-path reference with an empty authority is expected to be valid',
            '[draft6/format-uri-reference.json]: validation of URI References: a double quote in a path is expected to be invalid',
            '[draft6/format-uri-reference.json]: validation of URI References: square brackets outside an authority is expected to be invalid',
            '[draft6/format-uri-reference.json]: validation of URI References: a non-numeric port in a network-path reference is expected to be invalid',
            '[draft6/format-uri-reference.json]: validation of URI References: more than one at-sign in the authority is expected to be invalid',
            '[draft6/format-uri-reference.json]: validation of URI References: a leading zero in the IPv4 part of an IPv6 literal is expected to be invalid',
            '[draft6/format-uri-reference.json]: validation of URI References: a colon in the first segment of a relative-path reference is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: unescaped non US-ASCII characters is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: a network-path reference with an empty authority is expected to be valid',
            '[draft7/format-uri-reference.json]: validation of URI References: a double quote in a path is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: square brackets outside an authority is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: a non-numeric port in a network-path reference is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: more than one at-sign in the authority is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: a leading zero in the IPv4 part of an IPv6 literal is expected to be invalid',
            '[draft7/format-uri-reference.json]: validation of URI References: a colon in the first segment of a relative-path reference is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: unescaped non US-ASCII characters is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: a network-path reference with an empty authority is expected to be valid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: a double quote in a path is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: square brackets outside an authority is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: a non-numeric port in a network-path reference is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: more than one at-sign in the authority is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: a leading zero in the IPv4 part of an IPv6 literal is expected to be invalid',
            '[draft2019-09/format-uri-reference.json]: validation of URI References: a colon in the first segment of a relative-path reference is expected to be invalid',
        ];

        if ($this->is32Bit()) {
            // Test case contains a number which doesn't fit in 32 bits
            $skip[] = '[draft3/multipleOf.json]: large integer divisibleBy a small number: any integer is a multiple of 1e-8 is expected to be valid';
            foreach (['draft4', 'draft6', 'draft7', 'draft2019-09'] as $dialect) {
                $skip[] = sprintf('[%s/multipleOf.json]: small multiple of large integer: any integer is a multiple of 1e-8 is expected to be valid', $dialect);
            }
        }

        return in_array($name, $skip, true);
    }

    private function is32Bit(): bool
    {
        return PHP_INT_SIZE === 4;
    }

    /**
     * @param list<string> $tags
     *
     * @phpstan-return int-mask-of<Constraint::CHECK_MODE_*>
     */
    private function getCheckMode(string $dialect, array $tags): int
    {
        switch ($dialect) {
            case 'draft6':
            case 'draft7':
            case 'draft2019-09':
                $checkMode = Constraint::CHECK_MODE_NORMAL | Constraint::CHECK_MODE_STRICT;
                break;
            default:
                $checkMode = Constraint::CHECK_MODE_NORMAL;
        }

        if (in_array('format-annotation', $tags, true)) {
            $checkMode |= Constraint::CHECK_MODE_DISABLE_FORMAT;
        }

        return $checkMode;
    }
}
