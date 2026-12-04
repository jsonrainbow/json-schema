<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool\Validator;

use JsonSchema\Tool\Validator\UriValidator;
use PHPUnit\Framework\TestCase;

class UriValidatorTest extends TestCase
{
    /** @dataProvider validUriDataProvider */
    public function testValidUrisAreValidatedAsSuch(string $uri): void
    {
        self::assertTrue(UriValidator::isValid($uri));
    }

    /** @dataProvider invalidUriDataProvider */
    public function testInvalidUrisAreValidatedAsSuch(string $uri): void
    {
        self::assertFalse(UriValidator::isValid($uri));
    }

    public function validUriDataProvider(): \Generator
    {
        yield 'Simple HTTP URI' => ['uri' => 'https://example.com'];
        yield 'Subdomain HTTP URI' => ['uri' => 'https://sub.domain.example.com'];
        yield 'Full HTTP URI' => ['uri' => 'https://example.com:8080/path/to/resource?query=string#fragment'];
        yield 'Full FTP URI' => ['uri' => 'ftp://user:pass@ftp.example.com:21/path'];
        yield 'IPV6 HTTP URI' => ['uri' => 'http://[2001:db8::ff00:42:8329]'];
        yield 'Mailto URI' => ['uri' => 'mailto:user@example.com'];
        yield 'Data URI' => ['uri' => 'data:text/plain;charset=utf-8,Hello%20World!'];
        yield 'ISBN URN URI' => ['uri' => 'urn:isbn:0451450523'];
        yield 'OASIS URN URI' => ['uri' => 'urn:oasis:names:specification:docbook:dtd:xml:4.1.2'];
        yield 'Custom URI with underscore' => ['uri' => 'custom://reg_name/path/file.json'];
        yield 'Custom URI with tilde' => ['uri' => 'custom://reg~name/path/file.json'];
        yield 'File URI with implicit localhost (empty host)' => ['uri' => 'file:///path/to/file.txt'];
        yield 'File URI with explicit host' => ['uri' => 'file://some-host/path/to/file.txt'];
        yield 'File URI without any host' => ['uri' => 'file:/path/to/file.txt'];
        yield 'Unregistered scheme' => ['uri' => 'foo:bar'];
        yield 'Scheme in upper case' => ['uri' => 'HTTP://example.com'];
        yield 'Tag URI' => ['uri' => 'tag:example.com,2020:x'];
        yield 'Sub-delimiter in a reg-name' => ['uri' => 'http://a!b.com/'];
        yield 'Percent-encoded reg-name' => ['uri' => 'http://%65xample.com/'];
        yield 'Empty segment in a reg-name' => ['uri' => 'https://example..com'];
        yield 'IPvFuture literal' => ['uri' => 'http://[v1.fe]/'];
        yield 'Empty user in the userinfo' => ['uri' => 'http://:p@h/'];
        yield 'Empty authority' => ['uri' => 'http://'];
        yield 'Empty authority followed by a path' => ['uri' => 'http:///x'];
        yield 'Port with more than five digits' => ['uri' => 'https://example.com:65536'];
        yield 'Only a scheme' => ['uri' => 'mailto:'];
        yield 'Mailto with only a query' => ['uri' => 'mailto:?to=user@example.com'];
        yield 'Mailto with several addresses' => ['uri' => 'mailto:a@example.com,b@example.com'];
    }

    public function invalidUriDataProvider(): \Generator
    {
        yield 'Invalid schema' => ['uri' => 'ht!tp://example.com'];
        yield 'Missing schema' => ['uri' => '://example.com'];
        yield 'Invalid path characters with "<>"' => ['uri' => 'http://example.com/<>'];
        yield 'Invalid path characters with "{}"' => ['uri' => 'http://example.com/{bad}'];
        yield 'Invalid path characters with "^"' => ['uri' => 'http://example.com/^invalid'];
        yield 'Trailing new line' => ['uri' => "http://foo.bar/\n"];
        yield 'Lone percent sign' => ['uri' => 'http://example.com/%'];
        yield 'Incomplete percent-encoding triplet' => ['uri' => 'http://example.com/%A'];
        yield 'Percent-encoding with non-hex digits' => ['uri' => 'http://example.com/%6G'];
        yield 'Square bracket in the userinfo' => ['uri' => 'https://[@example.org/test.txt'];
        yield 'Leading zero in the IPv4 part of an IPv6 literal' => ['uri' => 'http://[::ffff:01.2.3.4]'];
        yield 'Relative reference' => ['uri' => '/path'];
        yield 'Network-path reference' => ['uri' => '//example.com'];
        yield 'Empty string' => ['uri' => ''];
    }
}
