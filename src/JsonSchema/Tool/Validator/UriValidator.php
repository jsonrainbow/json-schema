<?php

declare(strict_types=1);

namespace JsonSchema\Tool\Validator;

/**
 * Validates a URI as defined by RFC 3986, section 3.
 */
class UriValidator
{
    public static function isValid(string $uri): bool
    {
        return Rfc3986::isUri($uri);
    }
}
