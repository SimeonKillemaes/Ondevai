<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\PaymentReportValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Reporting a payment after shopping (US-12, US-13), including the failing cases. */
final class PaymentReportValidatorTest extends TestCase
{
    private PaymentReportValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new PaymentReportValidator();
    }

    private function input(array $overrides = []): array
    {
        return $overrides + ['store' => '1', 'amount' => '23,47', 'card_scanned' => 'yes'];
    }

    /** An accepted request with a complete checklist, at stores 1 and 3, helper with a card. */
    private function delivery(array $overrides = []): array
    {
        return $overrides + [
            'status' => 'accepted',
            'store_ids' => [1, 3],
            'items' => [['outcome' => 'bought'], ['outcome' => 'skipped']],
            'helper_card' => '2720004815162',
        ];
    }

    private function errors(array $input = [], array $delivery = []): array
    {
        return $this->validator->validate($this->input($input), $this->delivery($delivery))['errors'];
    }

    public function testValidReportWithScannedCard(): void
    {
        $result = $this->validator->validate($this->input(), $this->delivery());

        $this->assertSame(['errors' => [], 'storeId' => 1, 'amount' => '23.47', 'cardScanned' => true], $result);
    }

    public function testForgottenCardIsValidButNotScanned(): void
    {
        $result = $this->validator->validate($this->input(['card_scanned' => 'no']), $this->delivery());

        $this->assertSame([], $result['errors']);
        $this->assertFalse($result['cardScanned']);
    }

    public function testWithoutCardTheScanQuestionIsNotNeeded(): void
    {
        $result = $this->validator->validate($this->input(['card_scanned' => '']), $this->delivery(['helper_card' => null]));

        $this->assertSame([], $result['errors']);
        $this->assertFalse($result['cardScanned']);
    }

    public function testWithoutCardAnAnswerYesIsIgnored(): void
    {
        $this->assertFalse($this->validator->validate($this->input(['card_scanned' => 'yes']), $this->delivery(['helper_card' => null]))['cardScanned']);
    }

    public function testWithCardTheScanQuestionMustBeAnswered(): void
    {
        $this->assertSame(['card_scanned'], array_keys($this->errors(['card_scanned' => ''])));
        $this->assertSame(['card_scanned'], array_keys($this->errors(['card_scanned' => 'maybe'])));
    }

    // --- request and checklist ---

    public function testIncompleteChecklistIsRefused(): void
    {
        $errors = $this->errors([], ['items' => [['outcome' => 'bought'], ['outcome' => 'pending']]]);

        $this->assertSame('Handle every item on the checklist first.', $errors['payment']);
    }

    #[DataProvider('alreadyPaid')]
    public function testPaymentCanOnlyBeReportedOnce(string $status): void
    {
        $this->assertSame('This payment has already been reported.', $this->errors([], ['status' => $status])['payment']);
    }

    /** @return array<string, array{string}> */
    public static function alreadyPaid(): array
    {
        return ['bought' => ['bought'], 'delivered' => ['delivered'], 'closed' => ['closed']];
    }

    public function testRequestThatIsNotAcceptedIsRefused(): void
    {
        $this->assertArrayHasKey('payment', $this->errors([], ['status' => 'open']));
        $this->assertArrayHasKey('payment', $this->errors([], ['status' => 'cancelled']));
    }

    // --- store ---

    public function testStoreNotAllowedByTheRequestIsRefused(): void
    {
        $this->assertSame(['store'], array_keys($this->errors(['store' => '2'])));
    }

    public function testMissingStoreIsRefused(): void
    {
        $this->assertSame(['store'], array_keys($this->errors(['store' => ''])));
        $this->assertSame(['store'], array_keys($this->errors(['store' => 'abc'])));
    }

    // --- amount ---

    #[DataProvider('invalidAmounts')]
    public function testInvalidAmountIsRefused(string $amount): void
    {
        $this->assertSame(['amount'], array_keys($this->errors(['amount' => $amount])));
    }

    /** @return array<string, array{string}> */
    public static function invalidAmounts(): array
    {
        return [
            'empty' => [''],
            'zero' => ['0'],
            'zero with decimals' => ['0,00'],
            'negative' => ['-5'],
            'text' => ['abc'],
            'three decimals' => ['23,471'],
            'more than 1000' => ['1000,01'],
        ];
    }

    public function testAmountWithDecimalPointIsAccepted(): void
    {
        $this->assertSame('9.50', $this->validator->validate($this->input(['amount' => '9.5']), $this->delivery())['amount']);
    }

    public function testNothingIsReturnedWhenSomethingIsWrong(): void
    {
        $result = $this->validator->validate($this->input(['store' => '2']), $this->delivery());

        $this->assertNull($result['storeId']);
        $this->assertNull($result['amount']);
        $this->assertFalse($result['cardScanned']);
    }

    public function testNoPaymentWhenEveryItemIsSkipped(): void
    {
        $errors = $this->errors([], ['items' => [['outcome' => 'skipped'], ['outcome' => 'skipped']]]);

        $this->assertStringContainsString('nothing to pay', $errors['payment']);
    }
}
