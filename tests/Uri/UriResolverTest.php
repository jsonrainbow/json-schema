<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Uri;

use JsonSchema\Uri\UriResolver;
use PHPUnit\Framework\TestCase;

class UriResolverTest extends TestCase
{
    /**
     * @var UriResolver
     */
    private $resolver;

    public function setUp(): void
    {
        $this->resolver = new UriResolver();
    }

    public function testParse(): void
    {
        $this->assertEquals(
            [
                'scheme'    => 'http',
                'authority' => 'example.org',
                'path'      => '/path/to/file.json'
            ],
            $this->resolver->parse('http://example.org/path/to/file.json')
        );
    }

    public function testParseAnchor(): void
    {
        $this->assertEquals(
            [
                'scheme'    => 'http',
                'authority' => 'example.org',
                'path'      => '/path/to/file.json',
                'query'     => '',
                'fragment'  => 'foo'
            ],
            $this->resolver->parse('http://example.org/path/to/file.json#foo')
        );
    }

    public function testCombineRelativePathWithBasePath(): void
    {
        $this->assertEquals(
            '/foo/baz.json',
            UriResolver::combineRelativePathWithBasePath(
                'baz.json',
                '/foo/bar.json'
            )
        );
    }

    public function testCombineRelativePathWithBasePathAbsolute(): void
    {
        $this->assertEquals(
            '/baz/data.json',
            UriResolver::combineRelativePathWithBasePath(
                '/baz/data.json',
                '/foo/bar.json'
            )
        );
    }

    public function testCombineRelativePathWithBasePathRelativeSub(): void
    {
        $this->assertEquals(
            '/foo/baz/data.json',
            UriResolver::combineRelativePathWithBasePath(
                'baz/data.json',
                '/foo/bar.json'
            )
        );
    }

    public function testCombineRelativePathWithBasePathNoPath(): void
    {
        //needed for anchor-only urls
        $this->assertEquals(
            '/foo/bar.json',
            UriResolver::combineRelativePathWithBasePath(
                '',
                '/foo/bar.json'
            )
        );
    }

    /**
     * Covers https://github.com/justinrainbow/json-schema/issues/557
     * Relative paths yield wrong result.
     */
    public function testCombineRelativePathWithBasePathTraversingUp(): void
    {
        $this->assertEquals(
            '/var/packages/schema/UuidSchema.json',
            UriResolver::combineRelativePathWithBasePath(
                '../../../schema/UuidSchema.json',
                '/var/packages/foo/tests/UnitTests/DemoData/../../../schema/Foo/FooSchema_latest.json'
            )
        );
    }

    /**
     * @dataProvider excessParentSegmentCases
     */
    public function testCombineRelativePathWithBasePathDiscardsExcessParentSegments(string $expected, string $relativePath, string $basePath): void
    {
        $this->assertEquals($expected, UriResolver::combineRelativePathWithBasePath($relativePath, $basePath));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function excessParentSegmentCases(): array
    {
        return [
            // RFC 3986 section 5.2.4: a parent segment climbing past the root is discarded
            'more parents than segments' => ['/bar.json', '../../../bar.json', '/a/'],
            'parent against the root itself' => ['/bar.json', '../bar.json', '/'],
            // the root is never popped, but a real leading segment still is
            'parent against a relative base' => ['bar.json', '../bar.json', 'foo/baz.json'],
        ];
    }

    /**
     * @dataProvider rfc3986ReferenceResolutionCases
     */
    public function testResolveFollowsRfc3986(string $expected, string $uri, string $baseUri): void
    {
        $this->assertEquals($expected, $this->resolver->resolve($uri, $baseUri));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function rfc3986ReferenceResolutionCases(): array
    {
        return [
            // RFC 3986 section 5.2.4: a trailing dot segment leaves the path ending in "/"
            'trailing parent segment' => ['http://example.com/a/b/', 'x/..', 'http://example.com/a/b/c.json'],
            'trailing current segment' => ['http://example.com/x/', 'x/.', 'http://example.com/a.json'],
            'current segment only' => ['http://example.com/a/b/', '.', 'http://example.com/a/b/c'],
            'parent segment only' => ['http://example.com/a/', '..', 'http://example.com/a/b/c'],
            'parents up to the root' => ['http://example.com/', '../..', 'http://example.com/a'],
            'current segment with a slash' => ['http://example.com/a/b/', './', 'http://example.com/a/b/c'],
            'parent segment in an absolute path' => ['http://example.com/d', '/../d', 'http://example.com/a/b/c'],
            'trailing parent segment in an absolute path' => ['http://example.com/d/', '/d/e/..', 'http://example.com/a/b/c'],
            'trailing current segment in an absolute path' => ['http://example.com/d/', '/d/.', 'http://example.com/a/b/c'],
            'segment ending in a dot' => ['http://example.com/v1./b.json', 'v1./b.json', 'http://example.com/a.json'],
            'segment "0"' => ['http://example.com/a/0', '0', 'http://example.com/a/b'],
            // RFC 3986 section 5.2.2: a network-path reference keeps only the scheme of the base
            'network-path reference' => ['http://other.example.com/b.json', '//other.example.com/b.json', 'http://example.com/a.json'],
            'network-path reference with dot segments' => ['https://h/a/c?q#f', '//h/a/./b/../c?q#f', 'https://example.com/y'],
            'network-path reference without a path' => ['http://other.example.com?q', '//other.example.com?q', 'http://example.com/a.json'],
            'network-path reference against a file' => ['file://server/share/b.json', '//server/share/b.json', 'file:///schemas/a.json'],
            'network-path reference with a double slash' => ['http://h/a//b', '//h/a//b', 'http://example.com/a.json'],
        ];
    }

    /**
     * Deliberately differs from RFC 3986, which keeps the empty segment ("/a/b//c.json")
     */
    public function testResolveCollapsesDoubleSlashInRelativePath(): void
    {
        $this->assertSame(
            'http://example.com/a/b/c.json',
            $this->resolver->resolve('b//c.json', 'http://example.com/a/a.json')
        );
    }

    public function testResolveKeepsNetworkPathReferenceWithoutBase(): void
    {
        $this->assertSame('//example.com/a.json', $this->resolver->resolve('//example.com/a.json'));
    }

    public function testResolveDiscardsExcessParentSegments(): void
    {
        $this->assertEquals(
            'http://example.org/bar.json',
            $this->resolver->resolve('../../../bar.json', 'http://example.org/a/')
        );
    }

    public function testResolveAbsoluteUri(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json',
            $this->resolver->resolve(
                'http://example.org/foo/bar.json',
                null
            )
        );
    }

    public function testResolveRelativeUriNoBase(): void
    {
        $this->expectException(\JsonSchema\Exception\UriResolverException::class);
        $this->resolver->resolve('bar.json', null);
    }

    public function testResolveRelativeUriBaseDir(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json',
            $this->resolver->resolve(
                'bar.json',
                'http://example.org/foo/'
            )
        );
    }

    public function testResolveRelativeUriBaseFile(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json',
            $this->resolver->resolve(
                'bar.json',
                'http://example.org/foo/baz.json'
            )
        );
    }

    public function testResolveAnchor(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json#baz',
            $this->resolver->resolve(
                '#baz',
                'http://example.org/foo/bar.json'
            )
        );
    }

    public function testResolveAnchorWithFile(): void
    {
        $this->assertEquals(
            'http://example.org/foo/baz.json#baz',
            $this->resolver->resolve(
                'baz.json#baz',
                'http://example.org/foo/bar.json'
            )
        );
    }

    public function testResolveAnchorAnchor(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json#bazinga',
            $this->resolver->resolve(
                '#bazinga',
                'http://example.org/foo/bar.json#baz'
            )
        );
    }

    public function testResolveEmpty(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json',
            $this->resolver->resolve(
                '',
                'http://example.org/foo/bar.json'
            )
        );
    }

    public function testResolveRelativeUriAgainstBaseWithoutPath(): void
    {
        // RFC 3986 section 5.3: a base uri with an authority but an empty path merges onto '/'
        $this->assertEquals(
            'internal://mySchema/bar.json',
            $this->resolver->resolve(
                'bar.json',
                'internal://mySchema'
            )
        );
    }

    public function testResolveAnchorAgainstBaseWithoutPath(): void
    {
        // an anchor-only reference must not gain a path of its own
        $this->assertEquals(
            'internal://mySchema#/definitions/foo',
            $this->resolver->resolve(
                '#/definitions/foo',
                'internal://mySchema'
            )
        );
    }

    public function testResolveNullIsTreatedAsEmpty(): void
    {
        $this->assertNull($this->resolver->resolve(null, null));
        $this->assertEquals(
            'http://example.org/foo/bar.json?q=1',
            $this->resolver->resolve(
                null,
                'http://example.org/foo/bar.json?q=1#frag'
            )
        );
    }

    public function testResolveEmptyDropsTheFragmentOfTheBase(): void
    {
        $this->assertEquals(
            'http://example.org/foo/bar.json?q=1',
            $this->resolver->resolve(
                '',
                'http://example.org/foo/bar.json?q=1#frag'
            )
        );
    }

    /**
     * @dataProvider queryAndFragmentInheritanceCases
     */
    public function testResolveDoesNotInheritQueryAndFragmentFromBase(string $expected, string $uri, string $baseUri): void
    {
        $this->assertEquals($expected, $this->resolver->resolve($uri, $baseUri));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function queryAndFragmentInheritanceCases(): array
    {
        $base = 'http://example.org/foo/x.json?old#frag';

        return [
            // RFC 3986 section 5.3: neither is inherited when the reference has a path
            'plain reference' => ['http://example.org/foo/bar.json', 'bar.json', $base],
            'reference with its own query' => ['http://example.org/foo/bar.json?new', 'bar.json?new', $base],
            'reference with its own fragment' => ['http://example.org/foo/bar.json#f2', 'bar.json#f2', $base],
            'reference with both' => ['http://example.org/foo/bar.json?new#f2', 'bar.json?new#f2', $base],
            'absolute path reference' => ['http://example.org/abs.json', '/abs.json', $base],
            // a reference without a path or query of its own keeps the query of the base
            'bare fragment' => [
                'http://example.org/schema.json?q=1#/definitions/x',
                '#/definitions/x',
                'http://example.org/schema.json?q=1',
            ],
            // an empty query is supplied, not absent, so it replaces the one of the base
            'empty query' => ['http://example.org/foo/x.json', '?', $base],
            'empty query with a fragment' => ['http://example.org/foo/x.json#f2', '?#f2', $base],
        ];
    }

    /**
     * @dataProvider fragmentAgainstUrnBaseProvider
     */
    public function testResolveFragmentAgainstUrnBase(string $expected, string $uri, string $baseUri): void
    {
        // a urn has no authority, so it must neither gain one nor be taken for a local file path
        $this->assertEquals($expected, $this->resolver->resolve($uri, $baseUri));
    }

    public function fragmentAgainstUrnBaseProvider(): \Generator
    {
        yield 'json pointer' => [
            'urn:uuid:deadbeef-1234-ffff-ffff-4321feebdaed#/definitions/bar',
            '#/definitions/bar',
            'urn:uuid:deadbeef-1234-ffff-ffff-4321feebdaed',
        ];
        yield 'plain name' => [
            'urn:uuid:deadbeef-1234-ffff-ffff-4321feebdaed#something',
            '#something',
            'urn:uuid:deadbeef-1234-ffff-ffff-4321feebdaed',
        ];
        yield 'base fragment is replaced' => [
            'urn:example:foo#/definitions/bar',
            '#/definitions/bar',
            'urn:example:foo#something',
        ];
        yield 'q-component is kept' => [
            'urn:example:weather?=op=map&lat=39.56&lon=-104.85#/definitions/bar',
            '#/definitions/bar',
            'urn:example:weather?=op=map&lat=39.56&lon=-104.85',
        ];
    }

    public function testReversable(): void
    {
        $uri = 'scheme://user:password@authority/path?query#fragment';
        $split = $this->resolver->parse($uri);

        // check that the URI was split as expected
        $this->assertEquals([
            'scheme' => 'scheme',
            'authority' => 'user:password@authority',
            'path' => '/path',
            'query' => 'query',
            'fragment' => 'fragment'
        ], $split);

        // check that the recombined URI matches the original input
        $this->assertEquals($uri, $this->resolver->generate($split));
    }

    public function testRelativeFileAsRoot(): void
    {
        $this->assertEquals(
            'file://' . getcwd() . '/src/JsonSchema/Validator.php',
            $this->resolver->resolve(
                'Validator.php',
                'src/JsonSchema/SchemaStorage.php'
            )
        );
    }

    public function testRelativeDirectoryAsRoot(): void
    {
        $this->assertEquals(
            'file://' . getcwd() . '/src/JsonSchema/Validator.php',
            $this->resolver->resolve(
                'Validator.php',
                'src/JsonSchema'
            )
        );
    }

    public function testRelativeNonExistentFileAsRoot(): void
    {
        $this->assertEquals(
            'file://' . getcwd() . '/resolved.file',
            $this->resolver->resolve(
                'resolved.file',
                'test.file'
            )
        );
    }
}
