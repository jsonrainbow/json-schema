<?php

declare(strict_types=1);

namespace JsonSchema\Tests\Tool;

use JsonSchema\Tool\EcmaPatternConverter;
use PHPUnit\Framework\TestCase;

class EcmaPatternConverterTest extends TestCase
{
    /** @dataProvider matchingDataProvider */
    public function testConvertedPatternMatchesLikeEcma(string $pattern, string $subject, bool $expectedToMatch): void
    {
        self::assertSame($expectedToMatch ? 1 : 0, preg_match(EcmaPatternConverter::toPcre($pattern), $subject));
    }

    public static function matchingDataProvider(): \Generator
    {
        yield 'ASCII digit matches \d' => ['pattern' => '^\d+$', 'subject' => '42', 'expectedToMatch' => true];
        yield 'Arabic-Indic digit does not match \d' => ['pattern' => '^\d+$', 'subject' => '٣', 'expectedToMatch' => false];
        yield 'Arabic-Indic digit matches \D' => ['pattern' => '^\D$', 'subject' => '٣', 'expectedToMatch' => true];
        yield 'accented letter does not match \w' => ['pattern' => '^\w+$', 'subject' => 'é', 'expectedToMatch' => false];
        yield 'accented letter matches \W' => ['pattern' => '^\W$', 'subject' => 'é', 'expectedToMatch' => true];
        yield 'zero width no-break space matches \s' => ['pattern' => '^\s$', 'subject' => "\u{FEFF}", 'expectedToMatch' => true];
        yield 'paragraph separator matches \s' => ['pattern' => '^\s$', 'subject' => "\u{2029}", 'expectedToMatch' => true];
        yield 'em space matches \s' => ['pattern' => '^\s$', 'subject' => "\u{2003}", 'expectedToMatch' => true];
        yield 'zero width space does not match \s' => ['pattern' => '^\s$', 'subject' => "\u{200B}", 'expectedToMatch' => false];
        yield 'next line does not match \s' => ['pattern' => '^\s$', 'subject' => "\u{0085}", 'expectedToMatch' => false];
        yield 'mongolian vowel separator does not match \s' => ['pattern' => '^\s$', 'subject' => "\u{180E}", 'expectedToMatch' => false];
        yield 'zero width no-break space does not match \S' => ['pattern' => '^\S$', 'subject' => "\u{FEFF}", 'expectedToMatch' => false];
        yield 'next line matches \S' => ['pattern' => '^\S$', 'subject' => "\u{0085}", 'expectedToMatch' => true];
        yield 'non-whitespace control matches \S' => ['pattern' => '^\S$', 'subject' => "\u{0001}", 'expectedToMatch' => true];
        yield '\s inside a character class' => ['pattern' => '^[\s-]+$', 'subject' => "- \u{FEFF}", 'expectedToMatch' => true];
        yield '\S inside a character class' => ['pattern' => '^[\S]+$', 'subject' => 'a b', 'expectedToMatch' => false];
        yield '\w inside a character class' => ['pattern' => '^[\w-]+$', 'subject' => 'a-b_1', 'expectedToMatch' => true];
        yield '\w inside a character class stays ASCII' => ['pattern' => '^[\w]+$', 'subject' => 'é', 'expectedToMatch' => false];
        yield '\d inside a character class' => ['pattern' => '^[\d.]+$', 'subject' => '1.2', 'expectedToMatch' => true];
        yield '\d inside a negated character class' => ['pattern' => '^[^\d]+$', 'subject' => 'abc', 'expectedToMatch' => true];
        yield '\D inside a character class' => ['pattern' => '^[\D]+$', 'subject' => 'abc', 'expectedToMatch' => true];
        yield '\D inside a character class excludes ASCII digits' => ['pattern' => '^[\D]+$', 'subject' => 'a1', 'expectedToMatch' => false];
        yield '\W inside a character class' => ['pattern' => '^[\W]+$', 'subject' => '-é', 'expectedToMatch' => true];
        yield '\W inside a character class excludes word characters' => ['pattern' => '^[\W]+$', 'subject' => '_', 'expectedToMatch' => false];
        yield '. matches an ordinary character' => ['pattern' => '^.$', 'subject' => 'a', 'expectedToMatch' => true];
        yield '. does not match a line feed' => ['pattern' => '^.$', 'subject' => "\n", 'expectedToMatch' => false];
        yield '. does not match a carriage return' => ['pattern' => '^.$', 'subject' => "\r", 'expectedToMatch' => false];
        yield '. does not match a line separator' => ['pattern' => '^.$', 'subject' => "\u{2028}", 'expectedToMatch' => false];
        yield '. does not match a paragraph separator' => ['pattern' => '^.$', 'subject' => "\u{2029}", 'expectedToMatch' => false];
        yield 'dot inside a character class stays literal' => ['pattern' => '^[.]$', 'subject' => '.', 'expectedToMatch' => true];
        yield 'dot inside a character class matches nothing else' => ['pattern' => '^[.]$', 'subject' => 'a', 'expectedToMatch' => false];
        yield 'escaped dot stays literal' => ['pattern' => '^a\.b$', 'subject' => 'a.b', 'expectedToMatch' => true];
        yield 'escaped dot does not match an arbitrary character' => ['pattern' => '^a\.b$', 'subject' => 'axb', 'expectedToMatch' => false];
        yield 'escaped backslash before d' => ['pattern' => '^\\\\d$', 'subject' => '\d', 'expectedToMatch' => true];
        yield 'escaped closing bracket inside a character class' => ['pattern' => '^[\]\d]+$', 'subject' => ']1', 'expectedToMatch' => true];
        yield 'unescaped slash' => ['pattern' => '^a/b$', 'subject' => 'a/b', 'expectedToMatch' => true];
        yield 'escaped slash' => ['pattern' => '^a\/b$', 'subject' => 'a/b', 'expectedToMatch' => true];
        yield 'ECMA long property name for digits' => ['pattern' => '^\p{digit}$', 'subject' => '٣', 'expectedToMatch' => true];
        yield 'ECMA long property name for letters' => ['pattern' => '^\p{Letter}$', 'subject' => 'é', 'expectedToMatch' => true];
    }
}
