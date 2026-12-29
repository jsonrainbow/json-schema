<?php

declare(strict_types=1);

namespace JsonSchema\Constraints\Drafts\Draft2019;

use JsonSchema\Constraints\ConstraintInterface;
use JsonSchema\Entity\ErrorBagProxy;
use JsonSchema\Entity\JsonPointer;

class RefConstraint implements ConstraintInterface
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
        if (!property_exists($schema, '$ref')) {
            return;
        }

        // A $ref that cannot be resolved is a broken schema, not invalid data: the exception
        // is left to propagate rather than letting the value pass as if the $ref was absent.
        $refSchema = $this->factory->getSchemaStorage()->resolveRefSchema($schema);

        // A $ref to a part of another schema resource enters that resource as well
        $dynamicScope = $this->factory->getDynamicScope();
        $resource = null;
        if (is_object($refSchema) && !property_exists($refSchema, '$id')) {
            $resource = $this->factory->getSchemaStorage()->getSchema(explode('#', $schema->{'$ref'}, 2)[0]);
        }
        $entersResource = is_object($resource) && $resource !== ($dynamicScope->getResources()[0] ?? null);
        if ($entersResource) {
            $dynamicScope->enter($resource);
        }

        $schemaConstraint = $this->factory->createInstanceFor('schema');
        try {
            $schemaConstraint->check($value, $refSchema, $path, $i);
        } finally {
            if ($entersResource) {
                $dynamicScope->leave();
            }
        }

        if ($schemaConstraint->isValid()) {
            return;
        }

        $this->addErrors($schemaConstraint->getErrors());
    }
}
