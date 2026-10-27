<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\TillValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every check of the simulated Continente till (US-12), including the failing cases. */
final class TillValidatorTest extends TestCase
{
    private const STORE_IDS = [1, 2, 3, 4];
    private const HELPER_CARD = '2720004815162';

    private TillValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new TillValidator();
    }

    private function input(array $overrides = []): array
    {
        return $overrides + ['store' => '1', 'code' => 'RUI9P5XC', 'card_number' => self::HELPER_CARD, 'amount' => '23,47'];
    }

    /** An accepted request with a complete checklist, at stores 1 and 3. */
    private function request(array $overrides = []): array
    {
        return $overrides + [
            'status' => 'accepted',
            'store_ids' => [1, 3],
            'helper_card' => self::HELPER_CARD,
            'items' => [['outcome' => 'bought'], ['outcome' => 'skipped']],
        ];
    }

    private function errors(array $input = [], ?array $request = []): array
    {
        $request = $request === [] ? $this->request() : $request;

        return $this->validator->validate($this->input($input), $request, self::STORE_IDS)['errors'];
    }

    public function testValidPaymentIsAccepted(): void
    {
        $result = $this->validator->validate($this->input(), $this->request(), self::STORE_IDS);

        $this->assertSame([], $result['errors']);
        $this->assertSame('23.47', $result['amount']);
        $this->assertSame(self::HELPER_CARD, $result['card_number']);
    }

    public function testCardWithSpacesIsAccepted(): void
    {
        $this->assertSame([], $this->errors(['card_number' => '2720 0048 15162']));
    }

    // --- request code ---

    public function testEmptyCodeIsRejected(): void
    {
        $this->assertArrayHasKey('code', $this->errors(['code' => '']));
    }

    public function testUnknownCodeIsRejected(): void
    {
        $this->assertSame('There is no request with this code.', $this->errors([], null)['code']);
    }

    public function testRequestThatIsNotAcceptedYetIsRejected(): void
    {
        $this->assertSame('This request has not been accepted by a helper yet.', $this->errors([], $this->request(['status' => 'open']))['code']);
    }

    #[DataProvider('paidStatuses')]
    public function testRequestThatIsAlreadyPaidIsRejected(string $status): void
    {
        $this->assertSame('This request has already been paid.', $this->errors([], $this->request(['status' => $status]))['code']);
    }

    /** @return array<string, array{string}> */
    public static function paidStatuses(): array
    {
        return ['bought' => ['bought'], 'delivered' => ['delivered'], 'closed' => ['closed']];
    }

    public function testCancelledRequestIsRejected(): void
    {
        $this->assertArrayHasKey('code', $this->errors([], $this->request(['status' => 'cancelled'])));
    }

    public function testIncompleteChecklistIsRejected(): void
    {
        $errors = $this->errors([], $this->request(['items' => [['outcome' => 'bought'], ['outcome' => 'pending']]]));

        $this->assertStringContainsString('checklist', $errors['code']);
    }

    // --- store ---

    public function testStoreNotAllowedByTheRequestIsRejected(): void
    {
        $this->assertSame('This request cannot be bought at this store.', $this->errors(['store' => '2'])['store']);
    }

    public function testUnknownStoreIsRejected(): void
    {
        $this->assertArrayHasKey('store', $this->errors(['store' => '99']));
        $this->assertArrayHasKey('store', $this->errors(['store' => '']));
    }

    // --- card ---

    public function testSomeoneElsesCardIsRejected(): void
    {
        $this->assertSame('This card does not belong to the helper of this request.', $this->errors(['card_number' => '2720002342108'])['card_number']);
    }

    #[DataProvider('invalidCards')]
    public function testInvalidCardNumberIsRejected(string $card): void
    {
        $this->assertSame('A Cartão Continente number has 13 digits.', $this->errors(['card_number' => $card])['card_number']);
    }

    /** @return array<string, array{string}> */
    public static function invalidCards(): array
    {
        return ['empty' => [''], '12 digits' => ['272000481516'], 'letters' => ['27200048151AB']];
    }

    public function testHelperWithoutCardMustUseTheTaskPage(): void
    {
        $errors = $this->errors([], $this->request(['helper_card' => null]));

        $this->assertStringContainsString('no card linked', $errors['card_number']);
    }

    // --- amount ---

    #[DataProvider('invalidAmounts')]
    public function testInvalidAmountIsRejected(string $amount): void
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
        $result = $this->validator->validate($this->input(['amount' => '9.5']), $this->request(), self::STORE_IDS);

        $this->assertSame('9.50', $result['amount']);
    }

    public function testCodeIsNormalised(): void
    {
        $this->assertSame('RUI9P5XC', TillValidator::normaliseCode(' rui9 p5xc '));
    }

    public function testNoAmountIsReturnedWhenSomethingIsWrong(): void
    {
        $this->assertNull($this->validator->validate($this->input(['store' => '2']), $this->request(), self::STORE_IDS)['amount']);
    }
}
