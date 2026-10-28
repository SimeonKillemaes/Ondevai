<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\GroupRules;
use OndeVai\Services\InviteCodeGenerator;
use PHPUnit\Framework\TestCase;

final class InviteCodeGeneratorTest extends TestCase
{
    public function testCodeIsWellFormed(): void
    {
        $code = (new InviteCodeGenerator())->generate();

        $this->assertTrue(GroupRules::isWellFormedInviteCode($code), "generated: $code");
    }

    public function testCodeOnlyUsesUnambiguousCharacters(): void
    {
        $generator = new InviteCodeGenerator();
        for ($i = 0; $i < 200; $i++) {
            $this->assertDoesNotMatchRegularExpression('/[0O1lI]/', $generator->generate());
        }
    }

    public function testCodesAreRandom(): void
    {
        $generator = new InviteCodeGenerator();
        $codes = [];
        for ($i = 0; $i < 100; $i++) {
            $codes[] = $generator->generate();
        }

        $this->assertCount(100, array_unique($codes));
    }
}
