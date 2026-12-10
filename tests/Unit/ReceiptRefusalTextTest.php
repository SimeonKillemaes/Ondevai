<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Api\ApiError;
use OndeVai\Services\ReceiptRefusalText;
use PHPUnit\Framework\TestCase;

/** The plain-language reason per refusal code (US-37). */
final class ReceiptRefusalTextTest extends TestCase
{
    public function testEverySavedCodeIsAContractCodeWithItsOwnSentence(): void
    {
        $fallback = ReceiptRefusalText::reason('something_else', 'Joana');
        $sentences = [];
        foreach (ReceiptRefusalText::RECORDED_CODES as $code) {
            $this->assertNotNull(ApiError::tryFrom($code), $code);
            $sentences[$code] = ReceiptRefusalText::reason($code, 'Joana');
            $this->assertNotSame($fallback, $sentences[$code], $code);
        }
        $this->assertSame(count($sentences), count(array_unique($sentences)), 'one sentence per code');
    }

    public function testTheRequestersFirstNameIsUsedWhereItHelps(): void
    {
        $this->assertSame('This store is not one of the stores Joana chose.', ReceiptRefusalText::reason('store_not_allowed', 'Joana'));
        $this->assertStringContainsString('Joana', ReceiptRefusalText::reason('purchased_before_acceptance', 'Joana'));
    }

    public function testRefusalsThatAreNotAboutTheReceiptAreNotSaved(): void
    {
        foreach (['request_not_found', 'not_the_helper', 'request_not_accepted', 'already_matched', 'not_connected', 'invalid_body'] as $code) {
            $this->assertNotContains($code, ReceiptRefusalText::RECORDED_CODES, $code);
        }
    }
}
