<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class EscapeTest extends TestCase
{
    public function testEscapesScriptTags(): void
    {
        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            e('<script>alert(1)</script>')
        );
    }

    public function testEscapesQuotesSoAttributesCannotBeBrokenOutOf(): void
    {
        $this->assertSame('&quot; onmouseover=&apos;x&apos;', e('" onmouseover=\'x\''));
    }

    public function testEscapesAmpersand(): void
    {
        $this->assertSame('Fish &amp; chips', e('Fish & chips'));
    }

    public function testNullBecomesEmptyString(): void
    {
        $this->assertSame('', e(null));
    }

    public function testLeavesNormalTextAndAccentsUnchanged(): void
    {
        $this->assertSame('Inês, Matosinhos – 2 pães', e('Inês, Matosinhos – 2 pães'));
    }

    public function testInvalidUtf8IsReplacedInsteadOfReturningEmpty(): void
    {
        $this->assertSame("abc\u{FFFD}", e("abc\xFF"));
    }
}
