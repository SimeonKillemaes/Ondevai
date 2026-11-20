<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\ChecklistRules;
use PHPUnit\Framework\TestCase;

/** The in-store checklist (US-10). */
final class ChecklistRulesTest extends TestCase
{
    private const OTHER_BRAND_OK = ['brand' => 'Mimosa', 'rule' => 'other_brand_ok', 'outcome' => 'pending'];
    private const ONLY_THIS_BRAND = ['brand' => 'Delta', 'rule' => 'only_this_brand', 'outcome' => 'pending'];
    private const ANY_BRAND = ['brand' => null, 'rule' => 'other_brand_ok', 'outcome' => 'pending'];

    public function testOtherBrandIsAllowedWhenTheRuleSaysSo(): void
    {
        $this->assertSame(['bought', 'alternative', 'skipped'], ChecklistRules::allowedOutcomes(self::OTHER_BRAND_OK));
    }

    public function testOtherBrandIsNotAllowedForOnlyThisBrand(): void
    {
        $this->assertSame(['bought', 'skipped'], ChecklistRules::allowedOutcomes(self::ONLY_THIS_BRAND));
    }

    public function testOtherBrandMakesNoSenseWithoutABrand(): void
    {
        $this->assertSame(['bought', 'skipped'], ChecklistRules::allowedOutcomes(self::ANY_BRAND));
    }

    public function testValidChoicesAreAccepted(): void
    {
        $result = ChecklistRules::check(
            [self::OTHER_BRAND_OK, self::ONLY_THIS_BRAND, self::ANY_BRAND],
            ['alternative', 'skipped', 'bought']
        );

        $this->assertSame([], $result['errors']);
        $this->assertSame(['alternative', 'skipped', 'bought'], $result['outcomes']);
    }

    public function testOtherBrandForOnlyThisBrandIsRejectedOnThatItem(): void
    {
        $result = ChecklistRules::check([self::OTHER_BRAND_OK, self::ONLY_THIS_BRAND], ['bought', 'alternative']);

        $this->assertSame(['items.1'], array_keys($result['errors']));
    }

    public function testUnknownOutcomeIsRejected(): void
    {
        $result = ChecklistRules::check([self::ANY_BRAND], ['stolen']);

        $this->assertSame(['items.0'], array_keys($result['errors']));
    }

    public function testItemsNotChosenYetStayPending(): void
    {
        $result = ChecklistRules::check([self::ANY_BRAND, self::ANY_BRAND], ['bought']);

        $this->assertSame([], $result['errors']);
        $this->assertSame(['bought', 'pending'], $result['outcomes']);
    }

    public function testCheckoutIsOnlyPossibleWhenEveryItemIsHandled(): void
    {
        $this->assertFalse(ChecklistRules::isComplete([
            ['outcome' => 'bought'],
            ['outcome' => 'pending'],
        ]));
        $this->assertTrue(ChecklistRules::isComplete([
            ['outcome' => 'bought'],
            ['outcome' => 'alternative'],
            ['outcome' => 'skipped'],
        ]));
    }

    public function testAnEmptyListIsNeverComplete(): void
    {
        $this->assertFalse(ChecklistRules::isComplete([]));
    }

    public function testHandledCount(): void
    {
        $this->assertSame(2, ChecklistRules::handledCount([
            ['outcome' => 'bought'],
            ['outcome' => 'pending'],
            ['outcome' => 'skipped'],
        ]));
    }

    // --- nothing available (every item skipped) ---

    public function testNothingAvailableWhenEveryItemIsSkipped(): void
    {
        $this->assertTrue(ChecklistRules::nothingAvailable([['outcome' => 'skipped'], ['outcome' => 'skipped']]));
    }

    public function testOneItemBoughtOrReplacedMeansSomethingWasAvailable(): void
    {
        $this->assertFalse(ChecklistRules::nothingAvailable([['outcome' => 'skipped'], ['outcome' => 'bought']]));
        $this->assertFalse(ChecklistRules::nothingAvailable([['outcome' => 'alternative'], ['outcome' => 'skipped']]));
    }

    public function testAnItemNotHandledYetIsNotNothingAvailable(): void
    {
        $this->assertFalse(ChecklistRules::nothingAvailable([['outcome' => 'skipped'], ['outcome' => 'pending']]));
    }

    public function testAnEmptyListIsNotNothingAvailable(): void
    {
        $this->assertFalse(ChecklistRules::nothingAvailable([]));
    }
}
