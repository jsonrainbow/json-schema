<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool\Validator;

use JsonSchema\Tool\Validator\EmailValidator;
use PHPUnit\Framework\TestCase;

class EmailValidatorTest extends TestCase
{
    /** @dataProvider validEmailDataProvider */
    public function testValidEmailsAreValidatedAsSuch(string $email): void
    {
        self::assertTrue(EmailValidator::isValid($email));
    }

    /** @dataProvider invalidEmailDataProvider */
    public function testInvalidEmailsAreValidatedAsSuch(string $email): void
    {
        self::assertFalse(EmailValidator::isValid($email));
    }

    public function validEmailDataProvider(): \Generator
    {
        yield 'Simple address' => ['email' => 'joe.bloggs@example.com'];
        yield 'Quoted string with a space' => ['email' => '"joe bloggs"@example.com'];
        yield 'Quoted string with only a space' => ['email' => '" "@iana.org'];
        yield 'Quoted string with an at-sign' => ['email' => '"joe@bloggs"@example.com'];
        yield 'Quoted pair' => ['email' => '"\a"@iana.org'];
        yield 'Single-label domain' => ['email' => 'test@io'];
        yield 'Domain that looks like an IPv4 address' => ['email' => 'test@255.255.255.255'];
        yield 'IPv4 address literal' => ['email' => 'joe.bloggs@[127.0.0.1]'];
        yield 'IPv4 address literal with the highest number' => ['email' => 'joe.bloggs@[192.168.0.255]'];
        yield 'IPv6 address literal' => ['email' => 'joe.bloggs@[IPv6:::1]'];
        yield 'IPv6 address literal with a lowercase tag' => ['email' => 'a@[ipv6:::1]'];
        yield 'IPv4 address literal with leading zeros' => ['email' => 'a@[127.000.000.001]'];
        yield 'Full IPv6 address literal' => ['email' => 'a@[IPv6:1:2:3:4:5:6:7:8]'];
        yield 'Compressed IPv6 address literal with six groups' => ['email' => 'a@[IPv6:1:2:3::4:5:6]'];
        yield 'Full IPv6 address literal ending with an IPv4 address' => ['email' => 'a@[IPv6:1:2:3:4:5:6:1.2.3.4]'];
        yield 'Compressed IPv6 address literal ending with an IPv4 address' => ['email' => 'a@[IPv6:::ffff:1.2.3.4]'];
        yield 'Compressed IPv6 address literal with "::" before an IPv4 address' => ['email' => 'a@[IPv6:64:ff9b::192.0.2.33]'];
        yield 'Empty quoted string' => ['email' => '""@example.com'];
        yield 'Address of 254 octets' => ['email' => str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 61)];
    }

    public function invalidEmailDataProvider(): \Generator
    {
        yield 'Non-ASCII character in the local part' => ['email' => 'aé@iana.org'];
        yield 'Non-ASCII character in the domain' => ['email' => 'a@é.org'];
        yield 'Two subsequent dots in the local part' => ['email' => 'te..st@example.com'];
        yield 'Unquoted space in the local part' => ['email' => 'joe bloggs@example.com'];
        yield 'Trailing new line' => ['email' => "test@iana.org\n"];
        yield 'Domain ending with a dot' => ['email' => 'test@iana.org.'];
        yield 'Domain label starting with a hyphen' => ['email' => 'test@-iana.org'];
        yield 'Invalid IPv4 address literal' => ['email' => 'joe.bloggs@[127.0.0.300]'];
        yield 'IPv4 address literal with a number above 255' => ['email' => 'joe.bloggs@[192.168.0.256]'];
        yield 'Address literal that is not an address' => ['email' => 'test@[RFC-5322-domain-literal]'];
        yield 'Local part exceeding 64 octets' => ['email' => str_repeat('a', 65) . '@example.com'];
        yield 'Missing local part' => ['email' => '@example.com'];
        yield 'Unterminated quoted pair' => ['email' => '"\\"@example.com'];
        yield 'Domain label exceeding 63 octets' => ['email' => 'a@' . str_repeat('b', 64) . '.com'];
        yield 'Address exceeding 254 octets' => ['email' => str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 62)];
        yield 'IPv6 address literal with two "::"' => ['email' => 'a@[IPv6:1::2::3]'];
        yield 'IPv6 address literal with "::" standing for one group' => ['email' => 'a@[IPv6:1:2:3:4:5:6:7::]'];
        yield 'Compressed IPv6 address literal with seven groups' => ['email' => 'a@[IPv6:1::3:4:5:6:7:8]'];
        yield 'Compressed IPv6 address literal ending with an IPv4 address and five groups' => ['email' => 'a@[IPv6:1:2:3:4:5::1.2.3.4]'];
        yield 'IPv6 address literal with seven groups' => ['email' => 'a@[IPv6:2001:db8:1:2:3:4:5]'];
        yield 'IPv6 address literal with a later group of five digits' => ['email' => 'a@[IPv6:2001:12345::1]'];
        yield 'IPv6 address literal with a group of five digits' => ['email' => 'a@[IPv6:12345::]'];
        yield 'IPv4 address literal with three numbers' => ['email' => 'a@[1.2.3]'];
    }
}
