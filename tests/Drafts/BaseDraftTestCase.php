<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Drafts;

use JsonSchema\Tests\Constraints\BaseTestCase;
use JsonSchema\Tests\JsonSchemaTestSuiteTest;
use stdClass;

abstract class BaseDraftTestCase extends BaseTestCase
{
    /** @var string */
    protected const RELATIVE_TESTS_ROOT = '/../../vendor/json-schema/json-schema-test-suite/validation/tests';

    /** @var string */
    private $schemaUnderTest = '';

    /**
     * Guards against a silently empty suite, the cases are skipped when a data provider yields none
     */
    public function testTestSuiteYieldsCases(): void
    {
        self::assertNotEmpty(iterator_to_array($this->getValidTests()));
        self::assertNotEmpty(iterator_to_array($this->getInvalidTests()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    private function setUpTests(bool $isValid): array
    {
        $skippedTests = $this->getSkippedTests();
        $tests = [];

        foreach ($this->getSuites() as $filename => $suites) {
            if (in_array(basename($filename), $skippedTests, true)) {
                continue;
            }

            foreach ($suites as $suite) {
                foreach ($suite->tests as $test) {
                    if ($isValid === $test->valid) {
                        $tests[
                            $this->createDataSetPath($filename, $suite->description, $test->description)
                        ] = [json_encode($test->data), json_encode($suite->schema)];
                    }
                }
            }
        }

        return $tests;
    }

    public function getInvalidTests(): \Generator
    {
        yield from $this->setUpTests(false);
    }

    public function getValidTests(): \Generator
    {
        yield from $this->setUpTests(true);
    }

    /**
     * Returns the test cases compatible with the draft under test, keyed by the path of their file.
     * The format tests depend on the check mode and are left to JsonSchemaTestSuiteTest.
     *
     * @return array<string, list<stdClass>>
     */
    private function getSuites(): array
    {
        $testsRoot = __DIR__ . self::RELATIVE_TESTS_ROOT;
        $release = $this->getRelease();
        $suites = [];

        foreach (['', 'optional/'] as $directory) {
            foreach (glob($testsRoot . '/' . $directory . '*.json') as $file) {
                if (strpos(basename($file), 'format-') === 0) {
                    continue;
                }

                $suites[$directory . basename($file)] = array_values(array_filter(
                    json_decode(file_get_contents($file), false)->tests,
                    static function (stdClass $suite) use ($release): bool {
                        return JsonSchemaTestSuiteTest::isCompatible($suite->compatibility ?? null, $release);
                    }
                ));
            }
        }

        return $suites;
    }

    /**
     * {@inheritdoc}
     */
    protected function getUriRetrieverMock($schema): object
    {
        $this->schemaUnderTest = json_encode($schema);

        return parent::getUriRetrieverMock($schema);
    }

    /**
     * The same uri may refer to different schemas in different test cases, so only those of the case under test are used
     */
    protected function getExternalSchema(string $uri): stdClass
    {
        foreach ($this->getSuites() as $suites) {
            foreach ($suites as $suite) {
                if (isset($suite->externalSchemas->{$uri}) && json_encode($suite->schema) === $this->schemaUnderTest) {
                    return $suite->externalSchemas->{$uri};
                }
            }
        }

        return parent::getExternalSchema($uri);
    }

    /**
     * Returns the release number the suite uses for the draft in its `compatibility` field
     */
    abstract protected function getRelease(): int;

    /**
     * @return list<string>
     */
    abstract protected function getSkippedTests(): array;

    /**
     * Generates a readable path to Json Schema Test Suite data set under test
     */
    private function createDataSetPath(string $filename, string $suiteDesc, string $testCaseDesc): string
    {
        $separator = ' / ';

        return $filename . $separator . $suiteDesc . $separator . $testCaseDesc;
    }
}
