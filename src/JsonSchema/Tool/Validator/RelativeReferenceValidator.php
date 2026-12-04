<?php

declare(strict_types=1);

namespace JsonSchema\Tool\Validator;

/**
 * Validates a relative reference as defined by RFC 3986, section 4.2.
 */
class RelativeReferenceValidator
{
    public static function isValid(string $ref): bool
    {
        return Rfc3986::isRelativeReference($ref);
    }
}
