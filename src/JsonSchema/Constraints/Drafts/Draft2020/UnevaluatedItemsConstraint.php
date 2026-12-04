<?php

declare(strict_types=1);

namespace JsonSchema\Constraints\Drafts\Draft2020;

use JsonSchema\ConstraintError;
use JsonSchema\Constraints\ConstraintInterface;
use JsonSchema\Entity\ErrorBagProxy;
use JsonSchema\Entity\JsonPointer;

class UnevaluatedItemsConstraint implements ConstraintInterface
{
    use ErrorBagProxy;

    /** @var Factory */
    private $factory;

    public function __construct(?Factory $factory = null)
    {
        $this->factory = $factory ?: new Factory();
        $this->initialiseErrorBag($this->factory);
    }

    public function check(&$value, $schema = null, ?JsonPointer $path = null, $i = null): void
    {
        if (!is_object($schema) || !property_exists($schema, 'unevaluatedItems') || !is_array($value)) {
            return;
        }

        if ($schema->unevaluatedItems === true) {
            return;
        }

        $evaluated = $this->collectEvaluatedItems($schema, $value, $path);
        $unevaluated = array_diff_key($value, $evaluated);
        if (!$unevaluated) {
            return;
        }

        $basePath = $path ?? new JsonPointer('');
        foreach ($unevaluated as $index => $itemValue) {
            $itemPath = $basePath->withPropertyPaths(array_merge($basePath->getPropertyPaths(), [$index]));

            if (is_object($schema->unevaluatedItems)) {
                $itemConstraint = $this->factory->createInstanceFor('schema');
                $itemConstraint->check($itemValue, $schema->unevaluatedItems, $itemPath, $i);
                if ($itemConstraint->isValid()) {
                    continue;
                }

                $this->addErrors($itemConstraint->getErrors());
                continue;
            }

            $this->addError(ConstraintError::UNEVALUATED_ITEMS(), $itemPath, ['index' => $index]);
        }
    }

    /**
     * Unlike in Draft 2019-09, the evaluated items do not always form a prefix of the array,
     * as contains evaluates the items it matches, so the indexes of the evaluated items are collected.
     *
     * @param array<int, mixed>  $value
     * @param array<int, string> $visitedRefs
     * @param bool               $nested      Whether the schema is a subschema of the schema with the validated unevaluatedItems
     *
     * @return array<int, true> The indexes of the evaluated items as keys
     */
    private function collectEvaluatedItems(object $schema, array $value, ?JsonPointer $path = null, array $visitedRefs = [], bool $nested = false): array
    {
        $all = array_fill_keys(array_keys($value), true);
        $evaluated = [];

        if (property_exists($schema, '$ref') && is_string($schema->{'$ref'})) {
            $reference = $schema->{'$ref'};
            if (in_array($reference, $visitedRefs, true)) {
                return [];
            }

            try {
                $visitedRefs[] = $reference;
                $resolvedSchema = $this->factory->getSchemaStorage()->resolveRefSchema($schema);
                if (is_object($resolvedSchema)) {
                    $evaluated += $this->collectEvaluatedItems($resolvedSchema, $value, $path, $visitedRefs, true);
                }
            } catch (\Exception $e) {
                // Let the normal reference validation report resolution errors.
            }
        }

        // A nested unevaluatedItems applies to every item its subschema has not evaluated otherwise, so
        // a subschema containing it evaluates all items (it can only be valid if all of them were validated)
        if (property_exists($schema, 'unevaluatedItems') && ($nested || $schema->unevaluatedItems === true)) {
            return $all;
        }

        // items applies to all items after those covered by prefixItems
        if (property_exists($schema, 'items')) {
            return $all;
        }

        if (property_exists($schema, 'prefixItems') && is_array($schema->prefixItems)) {
            $evaluated += array_slice($all, 0, count($schema->prefixItems), true);
        }

        // contains evaluates the items it matches, even with minContains = 0
        if (property_exists($schema, 'contains')) {
            foreach ($value as $index => $item) {
                if ($this->schemaIsValid($schema->contains, $item, $path)) {
                    $evaluated[$index] = true;
                }
            }
        }

        foreach (['allOf', 'anyOf'] as $keyword) {
            if (!isset($schema->{$keyword}) || !is_array($schema->{$keyword})) {
                continue;
            }

            foreach ($schema->{$keyword} as $branch) {
                if (!is_object($branch) || !$this->schemaIsValid($branch, $value, $path)) {
                    continue;
                }

                $evaluated += $this->collectEvaluatedItems($branch, $value, $path, $visitedRefs, true);
            }
        }

        if (isset($schema->oneOf) && is_array($schema->oneOf)) {
            $validBranchCount = 0;
            $validBranches = [];
            foreach ($schema->oneOf as $branch) {
                if ($this->schemaIsValid($branch, $value, $path)) {
                    ++$validBranchCount;
                    if (is_object($branch)) {
                        $validBranches[] = $branch;
                    }
                }
            }

            if ($validBranchCount === 1 && count($validBranches) === 1) {
                $evaluated += $this->collectEvaluatedItems($validBranches[0], $value, $path, $visitedRefs, true);
            }
        }

        if (property_exists($schema, 'if')) {
            if ($this->schemaIsValid($schema->if, $value, $path)) {
                if (is_object($schema->if)) {
                    $evaluated += $this->collectEvaluatedItems($schema->if, $value, $path, $visitedRefs, true);
                }
                if (property_exists($schema, 'then') && is_object($schema->then) && $this->schemaIsValid($schema->then, $value, $path)) {
                    $evaluated += $this->collectEvaluatedItems($schema->then, $value, $path, $visitedRefs, true);
                }
            } elseif (property_exists($schema, 'else') && is_object($schema->else) && $this->schemaIsValid($schema->else, $value, $path)) {
                $evaluated += $this->collectEvaluatedItems($schema->else, $value, $path, $visitedRefs, true);
            }
        }

        return $evaluated;
    }

    /**
     * @param mixed $schema
     * @param mixed $value
     */
    private function schemaIsValid($schema, $value, ?JsonPointer $path = null): bool
    {
        $schemaConstraint = $this->factory->createInstanceFor('schema');
        $schemaConstraint->check($value, $schema, $path);

        return $schemaConstraint->isValid();
    }
}
