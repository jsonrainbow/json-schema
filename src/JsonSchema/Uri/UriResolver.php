<?php

declare(strict_types=1);

/*
 * This file is part of the JsonSchema package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace JsonSchema\Uri;

use JsonSchema\Exception\UriResolverException;
use JsonSchema\UriResolverInterface;

/**
 * Resolves JSON Schema URIs
 *
 * @author Sander Coolen <sander@jibber.nl>
 */
class UriResolver implements UriResolverInterface
{
    /**
     * Parses a URI into five main components
     *
     * @param string $uri
     *
     * @return array
     */
    public function parse($uri)
    {
        preg_match('|^(([^:/?#]+):)?(//([^/?#]*))?([^?#]*)(\?([^#]*))?(#(.*))?|', (string) $uri, $match);

        $components = [];
        if (5 < count($match)) {
            $components =  [
                'scheme'    => $match[2],
                'authority' => $match[4],
                'path'      => $match[5]
            ];
        }
        if (7 < count($match)) {
            $components['query'] = $match[7];
        }
        if (9 < count($match)) {
            $components['fragment'] = $match[9];
        }

        return $components;
    }

    /**
     * Builds a URI based on n array with the main components
     *
     * @param array $components
     *
     * @return string
     */
    public function generate(array $components)
    {
        $uri = $components['scheme'] . '://'
             . $components['authority']
             . $components['path'];

        if (array_key_exists('query', $components) && strlen($components['query'])) {
            $uri .= '?' . $components['query'];
        }
        if (array_key_exists('fragment', $components)) {
            $uri .= '#' . $components['fragment'];
        }

        return $uri;
    }

    /**
     * {@inheritdoc}
     */
    public function resolve($uri, $baseUri = null)
    {
        // treat non-uri base as local file path. A scheme without an authority (urn:) is still a uri,
        // a single letter before the colon is not, as that is a windows drive.
        if (
            !is_null($baseUri) &&
            !filter_var($baseUri, \FILTER_VALIDATE_URL) &&
            !preg_match('|^[^/]+://|u', $baseUri) &&
            !preg_match('|^[a-z][a-z0-9+.\-]+:|i', $baseUri)
        ) {
            if (is_file($baseUri)) {
                $baseUri = 'file://' . realpath($baseUri);
            } elseif (is_dir($baseUri)) {
                $baseUri = 'file://' . realpath($baseUri) . '/';
            } else {
                $baseUri = 'file://' . getcwd() . '/' . $baseUri;
            }
        }

        // a null reference used to pass as an empty one, keep accepting it
        $uri = (string) $uri;

        if ($uri === '' && (null === $baseUri || '' === $baseUri)) {
            return $baseUri;
        }

        // RFC 3986 section 5.2.2: a fragment-only reference keeps everything of the base but its
        // fragment. Handled up front as generate() cannot rebuild a base without an authority (urn:).
        if (strpos($uri, '#') === 0 && !is_null($baseUri)) {
            return explode('#', $baseUri, 2)[0] . $uri;
        }

        $components = $this->parse($uri);
        $path = $components['path'];

        if (!empty($components['scheme'])) {
            return $uri;
        }
        $baseComponents = $this->parse($baseUri);

        // RFC 3986 section 5.2.2: a network-path reference keeps only the scheme of the base
        if (strpos($uri, '//') === 0) {
            if (empty($baseComponents['scheme'])) {
                return $uri;
            }

            $components['scheme'] = $baseComponents['scheme'];
            // Double slashes are kept as the RFC defines, unlike in combineRelativePathWithBasePath()
            $components['path'] = self::removeDotSegments($path);

            return $this->generate($components);
        }
        $basePath = $baseComponents['path'];
        if ($path !== '' && $basePath === '' && $baseComponents['authority'] !== '') {
            // RFC 3986 section 5.3: when the base uri has an authority but an empty path,
            // the reference is merged onto '/' rather than being unresolvable.
            $basePath = '/';
        }

        $baseComponents['path'] = self::combineRelativePathWithBasePath($path, $basePath);

        // RFC 3986 section 5.2.2: the query of the base survives only for a reference that
        // carries neither a path nor a query of its own, such as a bare fragment. parse()
        // cannot tell an empty query from an absent one, both being '', so the delimiter is
        // looked for in the reference itself.
        $hasQuery = false !== strpos(explode('#', $uri, 2)[0], '?');

        if ('' !== $path || $hasQuery) {
            unset($baseComponents['query']);
        }
        if ($hasQuery && '' !== $components['query']) {
            $baseComponents['query'] = $components['query'];
        }

        // the fragment always comes from the reference and is never inherited
        unset($baseComponents['fragment']);
        if (isset($components['fragment'])) {
            $baseComponents['fragment'] = $components['fragment'];
        }

        return $this->generate($baseComponents);
    }

    /**
     * Tries to glue a relative path onto an absolute one
     *
     * @param string $relativePath
     * @param string $basePath
     *
     * @throws UriResolverException
     *
     * @return string Merged path
     */
    public static function combineRelativePathWithBasePath($relativePath, $basePath)
    {
        $relativePath = self::normalizePath($relativePath);
        if ($relativePath === '') {
            return $basePath;
        }
        if ($relativePath[0] === '/') {
            return self::removeDotSegments($relativePath);
        }
        if (!$basePath) {
            throw new UriResolverException(sprintf("Unable to resolve URI '%s' from base '%s'", $relativePath, $basePath));
        }

        $dirname = $basePath[strlen($basePath) - 1] === '/' ? $basePath : dirname($basePath);

        return self::removeDotSegments(rtrim($dirname, '/') . '/' . ltrim($relativePath, '/'));
    }

    /**
     * Removes the "." and ".." segments of a path, as RFC 3986 section 5.2.4 defines
     */
    private static function removeDotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $collapsedSegments = [];
        $segment = null;
        foreach ($segments as $segment) {
            if ($segment === '.') {
                continue;
            }
            if ($segment === '..') {
                // A parent segment climbing past the root is discarded rather than being an
                // error. The leading empty segment of an absolute path is the root itself, so
                // it is never popped.
                if ([] !== $collapsedSegments && [''] !== $collapsedSegments) {
                    array_pop($collapsedSegments);
                }
                continue;
            }
            $collapsedSegments[] = $segment;
        }

        // A path ending in a dot segment still ends in "/", the segment names a directory
        if ($segment === '.' || $segment === '..') {
            $collapsedSegments[] = '';
        }

        return implode('/', $collapsedSegments);
    }

    /**
     * Normalizes a URI path component by removing double slashes, the dot segments are left to removeDotSegments()
     *
     * @param string $path
     *
     * @return string
     */
    private static function normalizePath($path)
    {
        return preg_replace('|//|', '/', $path);
    }

    /**
     * @param string $uri
     *
     * @return bool
     */
    public function isValid($uri)
    {
        $components = $this->parse($uri);

        return !empty($components);
    }
}
