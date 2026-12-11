<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Api\ApiError;
use OndeVai\Services\ReceiptRefusalText;
use PHPUnit\Framework\TestCase;

/** The plain-language reason and next step per refusal code (US-37), all in one map. */
final class ReceiptRefusalTextTest extends TestCase
{
    /** Every error code of contract 3.2, as in its error table. */
    private const CONTRACT_32_CODES = [
        'invalid_key', 'invalid_body', 'not_connected', 'request_not_found', 'not_the_helper', 'request_not_accepted',
        'already_matched', 'receipt_already_used', 'items_incomplete', 'nothing_bought', 'brand_rule_broken',
        'line_already_used', 'purchase_time_missing', 'purchased_before_acceptance',
        'unavailable',
    ];

    public function testEveryCodeOfContract32HasItsOwnReasonAndANextStep(): void
    {
        $this->assertEqualsCanonicalizing(self::CONTRACT_32_CODES, ReceiptRefusalText::codes());

        $fallback = ReceiptRefusalText::reason('something_else', 'Joana');
        $reasons = [];
        foreach (self::CONTRACT_32_CODES as $code) {
            $this->assertNotNull(ApiError::tryFrom($code), $code);
            $reasons[$code] = ReceiptRefusalText::reason($code, 'Joana');
            $this->assertNotSame($fallback, $reasons[$code], $code);
            $this->assertNotSame('', ReceiptRefusalText::whatToDo($code), $code);
            $this->assertStringNotContainsString('{name}', $reasons[$code], $code);
        }
        $this->assertSame(count($reasons), count(array_unique($reasons)), 'one reason per code');
    }

    public function testTheMessagesFromTheSpecification(): void
    {
        $this->assertSame("Distill did not send every item of Joana's list.", ReceiptRefusalText::reason('items_incomplete', 'Joana'));
        $this->assertSame('The receipt is from before you accepted the request.', ReceiptRefusalText::reason('purchased_before_acceptance', 'Joana'));
        $this->assertSame('Nothing for this request is on the receipt.', ReceiptRefusalText::reason('nothing_bought', 'Joana'));
        $this->assertSame('Close it as nothing available.', ReceiptRefusalText::whatToDo('nothing_bought'));
    }

    public function testTheStoreCodesAreGoneSinceContract05(): void
    {
        foreach (['store_unknown', 'store_not_allowed'] as $code) {
            $this->assertNull(ApiError::tryFrom($code), $code);
            $this->assertNotContains($code, ReceiptRefusalText::codes(), $code);
            $this->assertNotContains($code, ReceiptRefusalText::RECORDED_CODES, $code);
        }
    }

    public function testOnlyRefusalsAboutTheReceiptAreSaved(): void
    {
        foreach (ReceiptRefusalText::RECORDED_CODES as $code) {
            $this->assertContains($code, self::CONTRACT_32_CODES, $code);
        }
        foreach (['request_not_found', 'not_the_helper', 'request_not_accepted', 'already_matched', 'not_connected', 'invalid_body'] as $code) {
            $this->assertNotContains($code, ReceiptRefusalText::RECORDED_CODES, $code);
        }
    }
}
