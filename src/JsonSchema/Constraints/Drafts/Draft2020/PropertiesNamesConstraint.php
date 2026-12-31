<?php

declare(strict_types=1);

namespace JsonSchema\Constraints\Drafts\Draft2020;

use JsonSchema\ConstraintError;
use JsonSchema\Constraints\Constraint;
use JsonSchema\Constraints\ConstraintInterface;
use JsonSchema\Entity\ErrorBagProxy;
use JsonSchema\Entity\JsonPointer;

class PropertiesNamesConstraint implements ConstraintInterface
{
    use ErrorBagProxy;

    /** @var Factory */
    private $factory;

    public function __construct(?Factory $factory = null)
    {
        $this->factory = $factory ?: new Factory();
        $this->initialiseErrorBag($this->factory);
    }

    /** @param mixed $value */
    public function check(&$value, $schema = null, ?JsonPointer $path = null, $i = null): void
    {
        if (!property_exists($schema, 'propertyNames')) {
            return;
        }

        if (!is_object($value)) {
            return;
        }
        if ($schema->propertyNames === true) {
            return;
        }

        // PHP turns numeric property names into integer keys, while property names are always strings
        $propertyNames = array_map('strval', array_keys(get_object_vars($value)));

        // the property names are checked without exceptions, so that a violation is reported as a propertyNames error
        $violations = [];
        $initialConfig = $this->factory->getConfig();
        $this->factory->removeConfig(Constraint::CHECK_MODE_EXCEPTIONS);
        try {
            $nameConstraint = new Draft2020Constraint($this->factory);
            foreach ($propertyNames as $propertyName) {
                $nameConstraint->reset();
                $nameConstraint->check($propertyName, $schema->propertyNames, $path, $i);

                $violatedKeywords = array_unique(array_map(static function (array $error): string {
                    return $error['constraint']['name'];
                }, $nameConstraint->getErrors()));
                foreach ($violatedKeywords as $violatedKeyword) {
                    $violations[] = ['name' => $propertyName, 'violating' => $violatedKeyword, 'propertyNames' => $schema->propertyNames];
                }
            }
        } finally {
            $this->factory->setConfig($initialConfig);
        }

        foreach ($violations as $violation) {
            $this->addError(ConstraintError::PROPERTY_NAMES(), $path, $violation);
        }
    }
}
