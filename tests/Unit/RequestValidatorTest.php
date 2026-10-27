<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use DateTimeImmutable;
use OndeVai\Services\RequestValidator;
use OndeVai\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every rule for a new request (US-02/03, US-04, US-05), with the failing cases. */
final class RequestValidatorTest extends TestCase
{
    private const STORE_IDS = [1, 2, 3, 4];
    private const MEMBER_GROUP_IDS = [1, 2];

    private RequestValidator $validator;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->validator = new RequestValidator();
        $this->now = (new FixedClock('2026-10-27 12:00'))->now(); // Lisbon time
    }

    /** A request that passes every rule; tests change one part. */
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'items' => [
                ['product' => 'Leite meio-gordo 1 L', 'brand' => 'Mimosa', 'quantity' => '6', 'rule' => 'only_this_brand'],
                ['product' => 'Bananas', 'brand' => '', 'quantity' => '1', 'rule' => 'other_brand_ok'],
            ],
            'stores' => ['1'],
            'deadline' => '2026-10-28T18:00',
            'estimated_total' => '',
            'everyone' => true,
            'groups' => [],
        ];
    }

    private function errors(array $overrides = []): array
    {
        return $this->validator->validate($this->input($overrides), self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now)['errors'];
    }

    private function item(array $overrides = []): array
    {
        return $overrides + ['product' => 'Arroz', 'brand' => '', 'quantity' => '1', 'rule' => 'other_brand_ok'];
    }

    // --- a valid request ---

    public function testValidRequestGivesADraft(): void
    {
        $result = $this->validator->validate($this->input(), self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now);

        $this->assertSame([], $result['errors']);
        $draft = $result['draft'];
        $this->assertCount(2, $draft->items);
        $this->assertSame(['product' => 'Leite meio-gordo 1 L', 'brand' => 'Mimosa', 'quantity' => 6, 'rule' => 'only_this_brand'], $draft->items[0]);
        $this->assertSame([1], $draft->storeIds);
        $this->assertSame('2026-10-28T18:00:00+00:00', $draft->deadline->format(DATE_ATOM), 'Lisbon winter time is UTC+0');
        $this->assertNull($draft->estimatedTotal);
        $this->assertTrue($draft->visibleToAll);
    }

    // --- items ---

    public function testNoItemsIsRejected(): void
    {
        $this->assertArrayHasKey('items', $this->errors(['items' => []]));
    }

    public function testOnlyEmptyRowsIsRejected(): void
    {
        $this->assertArrayHasKey('items', $this->errors(['items' => [$this->item(['product' => '', 'brand' => '']), $this->item(['product' => ''])]]));
    }

    public function testEmptyRowsBetweenItemsAreIgnored(): void
    {
        $result = $this->validator->validate(
            $this->input(['items' => [$this->item(), $this->item(['product' => '', 'quantity' => '1']), $this->item(['product' => 'Sal'])]]),
            self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now
        );

        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['draft']->items);
    }

    public function testBrandWithoutProductIsRejectedOnThatRow(): void
    {
        $errors = $this->errors(['items' => [$this->item(), $this->item(['product' => '', 'brand' => 'Mimosa'])]]);

        $this->assertSame(['items.1.product'], array_keys($errors));
    }

    public function testTooLongProductIsRejected(): void
    {
        $this->assertArrayHasKey('items.0.product', $this->errors(['items' => [$this->item(['product' => str_repeat('a', 101)])]]));
    }

    public function testTooLongBrandIsRejected(): void
    {
        $this->assertArrayHasKey('items.0.brand', $this->errors(['items' => [$this->item(['brand' => str_repeat('a', 61)])]]));
    }

    #[DataProvider('invalidQuantities')]
    public function testInvalidQuantityIsRejected(string $quantity): void
    {
        $this->assertSame(['items.0.quantity'], array_keys($this->errors(['items' => [$this->item(['quantity' => $quantity])]])));
    }

    /** @return array<string, array{string}> */
    public static function invalidQuantities(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-1'],
            'empty' => [''],
            'decimal' => ['1.5'],
            'text' => ['abc'],
            'more than 99' => ['100'],
        ];
    }

    public function testQuantityOf99IsAccepted(): void
    {
        $this->assertSame([], $this->errors(['items' => [$this->item(['quantity' => '99'])]]));
    }

    public function testMoreThan30ItemsIsRejected(): void
    {
        $this->assertArrayHasKey('items', $this->errors(['items' => array_fill(0, 31, $this->item())]));
        $this->assertSame([], $this->errors(['items' => array_fill(0, 30, $this->item())]));
    }

    public function testWithoutBrandTheRuleIsAlwaysOtherBrandOk(): void
    {
        $result = $this->validator->validate(
            $this->input(['items' => [$this->item(['brand' => '', 'rule' => 'only_this_brand'])]]),
            self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now
        );

        $this->assertSame([], $result['errors']);
        $this->assertSame(['product' => 'Arroz', 'brand' => null, 'quantity' => 1, 'rule' => 'other_brand_ok'], $result['draft']->items[0]);
    }

    public function testUnknownRuleWithBrandIsRejected(): void
    {
        $this->assertArrayHasKey('items.0.rule', $this->errors(['items' => [$this->item(['brand' => 'Mimosa', 'rule' => 'whatever'])]]));
    }

    // --- stores ---

    public function testNoStoreIsRejected(): void
    {
        $this->assertArrayHasKey('stores', $this->errors(['stores' => []]));
    }

    public function testUnknownStoreIsRejected(): void
    {
        $this->assertArrayHasKey('stores', $this->errors(['stores' => ['1', '99']]));
    }

    public function testTheSameStoreTwiceIsSavedOnce(): void
    {
        $result = $this->validator->validate($this->input(['stores' => ['2', '2', '3']]), self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now);

        $this->assertSame([2, 3], $result['draft']->storeIds);
    }

    // --- deadline ---

    #[DataProvider('invalidDeadlines')]
    public function testInvalidDeadlineIsRejected(string $deadline): void
    {
        $this->assertSame(['deadline'], array_keys($this->errors(['deadline' => $deadline])));
    }

    /** @return array<string, array{string}> now is 2026-10-27 12:00 */
    public static function invalidDeadlines(): array
    {
        return [
            'empty' => [''],
            'not a date' => ['tomorrow'],
            'impossible date' => ['2026-02-31T10:00'],
            'in the past' => ['2026-10-27T11:59'],
            'exactly now' => ['2026-10-27T12:00'],
            'one minute more than 7 days' => ['2026-11-03T12:01'],
        ];
    }

    public function testDeadlineExactly7DaysAheadIsAccepted(): void
    {
        $this->assertSame([], $this->errors(['deadline' => '2026-11-03T12:00']));
    }

    public function testDeadlineOneMinuteAheadIsAccepted(): void
    {
        $this->assertSame([], $this->errors(['deadline' => '2026-10-27T12:01']));
    }

    // --- estimated total ---

    #[DataProvider('validEstimates')]
    public function testValidEstimateIsSavedWithTwoDecimals(string $typed, string $saved): void
    {
        $result = $this->validator->validate($this->input(['estimated_total' => $typed]), self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now);

        $this->assertSame($saved, $result['draft']->estimatedTotal);
    }

    /** @return array<string, array{string, string}> */
    public static function validEstimates(): array
    {
        return [
            'whole euros' => ['25', '25.00'],
            'decimal comma' => ['12,50', '12.50'],
            'decimal point' => ['12.5', '12.50'],
            'maximum' => ['1000', '1000.00'],
        ];
    }

    #[DataProvider('invalidEstimates')]
    public function testInvalidEstimateIsRejected(string $estimate): void
    {
        $this->assertSame(['estimated_total'], array_keys($this->errors(['estimated_total' => $estimate])));
    }

    /** @return array<string, array{string}> */
    public static function invalidEstimates(): array
    {
        return [
            'zero' => ['0'],
            'zero with decimals' => ['0,00'],
            'negative' => ['-5'],
            'text' => ['abc'],
            'three decimals' => ['1,234'],
            'more than 1000' => ['1000,01'],
        ];
    }

    // --- visibility ---

    public function testNoVisibilityIsRejected(): void
    {
        $this->assertArrayHasKey('visibility', $this->errors(['everyone' => false, 'groups' => []]));
    }

    public function testOnlyAGroupIsEnough(): void
    {
        $result = $this->validator->validate($this->input(['everyone' => false, 'groups' => ['2']]), self::STORE_IDS, self::MEMBER_GROUP_IDS, $this->now);

        $this->assertSame([], $result['errors']);
        $this->assertFalse($result['draft']->visibleToAll);
        $this->assertSame([2], $result['draft']->groupIds);
    }

    public function testGroupTheUserIsNotAMemberOfIsRejected(): void
    {
        $this->assertArrayHasKey('visibility', $this->errors(['everyone' => true, 'groups' => ['1', '7']]));
    }

    // --- everything wrong at once ---

    public function testEveryProblemIsReportedAtOnce(): void
    {
        $errors = $this->errors([
            'items' => [],
            'stores' => [],
            'deadline' => '',
            'estimated_total' => '0',
            'everyone' => false,
            'groups' => [],
        ]);

        $keys = array_keys($errors);
        sort($keys);
        $this->assertSame(['deadline', 'estimated_total', 'items', 'stores', 'visibility'], $keys);
    }
}
