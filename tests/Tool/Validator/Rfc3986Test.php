<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool\Validator;

use JsonSchema\Tool\Validator\Rfc3986;
use PHPUnit\Framework\TestCase;

class Rfc3986Test extends TestCase
{
    /** @dataProvider referenceDataProvider */
    public function testUri(string $value, bool $isUri): void
    {
        self::assertSame($isUri, Rfc3986::isUri($value));
    }

    /** @dataProvider referenceDataProvider */
    public function testRelativeReference(string $value, bool $isUri, bool $isRelativeReference): void
    {
        self::assertSame($isRelativeReference, Rfc3986::isRelativeReference($value));
    }

    /** @dataProvider referenceDataProvider */
    public function testUriReference(string $value, bool $isUri, bool $isRelativeReference): void
    {
        self::assertSame($isUri || $isRelativeReference, Rfc3986::isUriReference($value));
    }

    public function referenceDataProvider(): \Generator
    {
        yield 'Full URI' => ['https://user:pass@example.com:8080/a/b?q=1#f', true, false];
        yield 'Scheme with digits and symbols' => ['a1+b-c.d:x', true, false];
        yield 'Scheme in upper case' => ['HTTP://example.com', true, false];
        yield 'Scheme starting with a digit' => ['1a:x', false, false];
        yield 'Only a scheme' => ['urn:', true, false];
        yield 'Path-rootless with a colon' => ['urn:a:b', true, false];
        yield 'Empty port' => ['http://example.com:/', true, false];
        yield 'Port with many digits' => ['http://example.com:123456/', true, false];
        yield 'Non-numeric port' => ['http://example.com:8a/', false, false];
        yield 'IPv4 address' => ['http://192.168.0.1/', true, false];
        yield 'IPv6 literal' => ['http://[2001:db8::1]/', true, false];
        yield 'IPv6 literal after a userinfo' => ['http://user@[2001:db8::1]/', true, false];
        yield 'Invalid IPv6 literal after a userinfo' => ['http://user@[1::2::3]/', false, false];
        yield 'IPv6 literal with seven groups and "::"' => ['http://[1:2:3:4:5:6:7::]/', true, false];
        yield 'IPv6 literal ending with an IPv4 address' => ['http://[::ffff:192.168.0.1]/', true, false];
        yield 'IPv6 literal with nine groups' => ['http://[1:2:3:4:5:6:7:8:9]/', false, false];
        yield 'IPv6 literal with two "::"' => ['http://[1::2::3]/', false, false];
        yield 'IPv6 literal with a leading zero in the IPv4 part' => ['http://[::ffff:01.2.3.4]/', false, false];
        yield 'IPv6 literal with a zone identifier' => ['http://[fe80::1%25eth0]/', false, false];
        yield 'IPv4 address in brackets' => ['http://[1.2.3.4]/', false, false];
        yield 'IPvFuture literal' => ['http://[v1.fe:x]/', true, false];
        yield 'IPvFuture literal in upper case' => ['http://[V1F.a]/', true, false];
        yield 'IPvFuture literal without an address' => ['http://[v1.]/', false, false];
        yield 'Text after an IP literal' => ['http://[::1]x/', false, false];
        yield 'Two at-signs in the authority' => ['http://a@b@example.com/', false, false];
        yield 'Query and fragment with slashes and question marks' => ['http://h/?a/b?c#d/e?f', true, false];
        yield 'Second number sign' => ['http://h/#a#b', false, false];
        yield 'Percent-encoded triplet' => ['http://h/%41%c3%a9', true, false];
        yield 'Incomplete percent-encoding triplet' => ['http://h/%4', false, false];
        yield 'Space' => ['http://h/a b', false, false];
        yield 'Non-ASCII character' => ['http://h/é', false, false];
        yield 'Trailing new line' => ["http://h/\n", false, false];
        yield 'Empty string' => ['', false, true];
        yield 'Network-path reference' => ['//example.com/a', false, true];
        yield 'Empty authority' => ['//', false, true];
        yield 'Empty authority followed by a path' => ['///a', false, true];
        yield 'Absolute-path reference' => ['/a/b', false, true];
        yield 'Relative-path reference' => ['a/b:c', false, true];
        yield 'Colon in the first segment' => ['a:b/c', true, false];
        yield 'Colon in the first segment that cannot be a scheme' => ['1:b', false, false];
        yield 'Colon after a dot-segment' => ['./1:b', false, true];
        yield 'Query only' => ['?a', false, true];
        yield 'Fragment only' => ['#a', false, true];
        yield 'Backslash' => ['a\\b', false, false];
    }
}
