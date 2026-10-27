<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\RequestCodeGenerator;
use PHPUnit\Framework\TestCase;

final class RequestCodeGeneratorTest extends TestCase
{
    public function testCodeHas8AllowedCharacters(): void
    {
        $code = (new RequestCodeGenerator())->generate();

        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', $code);
    }

    public function testCodesNeverContainConfusingCharacters(): void
    {
        $generator = new RequestCodeGenerator();
        $all = '';
        for ($i = 0; $i < 500; $i++) {
            $all .= $generator->generate();
        }

        foreach (['0', 'O', '1', 'I'] as $confusing) {
            $this->assertStringNotContainsString($confusing, $all);
        }
    }

    public function testCodesAreRandom(): void
    {
        $generator = new RequestCodeGenerator();
        $codes = [];
        for ($i = 0; $i < 200; $i++) {
            $codes[] = $generator->generate();
        }

        $this->assertCount(200, array_unique($codes));
    }
}
