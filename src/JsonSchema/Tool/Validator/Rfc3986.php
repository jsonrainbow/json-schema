<?php

declare(strict_types=1);

namespace JsonSchema\Tool\Validator;

/**
 * Matches the URI, relative-ref and URI-reference grammar of RFC 3986, sections 3, 4.1 and 4.2.
 *
 * @internal
 */
class Rfc3986
{
    public static function isUri(string $value): bool
    {
        return self::matches($value, true, false);
    }

    public static function isRelativeReference(string $value): bool
    {
        return self::matches($value, false, true);
    }

    public static function isUriReference(string $value): bool
    {
        return self::matches($value, true, true);
    }

    private static function matches(string $value, bool $allowAbsolute, bool $allowRelative): bool
    {
        $unreservedSubDelims = 'A-Za-z0-9\-._~!$&\'()*+,;=';
        // Matches runs of characters possessively, keeping long values within the PCRE backtracking limits
        $chars = static function (string $extra) use ($unreservedSubDelims): string {
            return '(?:[' . $unreservedSubDelims . $extra . ']++|%[0-9A-Fa-f]{2})';
        };

        $scheme = '[A-Za-z][A-Za-z0-9+\-.]*+';
        $ipvFuture = '[vV][0-9A-Fa-f]++\.[' . $unreservedSubDelims . ':]++';
        $authority = '(?:' . $chars(':') . '*+@)?(?:\[(?:[0-9A-Fa-f:.]++|' . $ipvFuture . ')]|' . $chars('') . '*+)(?::[0-9]*+)?';
        $pathAbempty = '(?:\/' . $chars(':@') . '*+)*+';
        $pathAbsolute = '\/(?:' . $chars(':@') . '++' . $pathAbempty . ')?';
        $pathRootless = $chars(':@') . '++' . $pathAbempty;
        $pathNoScheme = $chars('@') . '++' . $pathAbempty;
        $query = '(?:\?' . $chars(':@\/?') . '*+)?';
        $fragment = '(?:#' . $chars(':@\/?') . '*+)?';

        $hierPart = '(?:\/\/' . $authority . $pathAbempty . '|' . $pathAbsolute . '|' . $pathRootless . '|)';
        $relativePart = '(?:\/\/' . $authority . $pathAbempty . '|' . $pathAbsolute . '|' . $pathNoScheme . '|)';
        $absolute = $scheme . ':' . $hierPart;
        if ($allowAbsolute && $allowRelative) {
            $pattern = '(?:' . $absolute . '|' . $relativePart . ')';
        } elseif ($allowAbsolute) {
            $pattern = $absolute;
        } else {
            $pattern = $relativePart;
        }

        if (preg_match('/^' . $pattern . $query . $fragment . '\z/', $value) !== 1) {
            return false;
        }

        // The grammar only checks the characters of an IP literal, its address is checked separately
        if (preg_match('/^(?:' . $scheme . ':)?\/\/(?:[^\/?#@]*+@)?\[(?<ipLiteral>[0-9A-Fa-f:.]++)]/', $value, $matches) === 1) {
            return filter_var($matches['ipLiteral'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        return true;
    }
}
