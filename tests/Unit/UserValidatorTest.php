<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\UserValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserValidatorTest extends TestCase
{
    private const STORE_IDS = [1, 2, 3, 4];

    private UserValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new UserValidator();
    }

    /** @return array<string, string> a registration that passes every rule */
    private function validRegistration(): array
    {
        return [
            'name' => 'Inês Almeida',
            'email' => 'ines@example.com',
            'password' => 'abcde',
            'address' => 'Rua Brito Capelo 210',
            'postcode' => '4450-068',
            'home_store_id' => '1',
        ];
    }

    public function testValidRegistrationHasNoErrors(): void
    {
        $this->assertSame([], $this->validator->validateRegistration($this->validRegistration(), self::STORE_IDS));
    }

    public function testEmptyRegistrationReportsEveryField(): void
    {
        $errors = $this->validator->validateRegistration([], self::STORE_IDS);

        $this->assertSame(
            ['address', 'email', 'home_store_id', 'name', 'password', 'postcode'],
            $this->sortedKeys($errors)
        );
    }

    // --- email ---

    #[DataProvider('invalidEmails')]
    public function testInvalidEmailIsRejected(string $email): void
    {
        $input = ['email' => $email] + $this->validRegistration();

        $this->assertArrayHasKey('email', $this->validator->validateRegistration($input, self::STORE_IDS));
    }

    /** @return array<string, array{string}> */
    public static function invalidEmails(): array
    {
        return [
            'empty' => [''],
            'no @' => ['ines.example.com'],
            'no domain' => ['ines@'],
            'space inside' => ['ines almeida@example.com'],
        ];
    }

    public function testEmailIsNormalisedToLowerCase(): void
    {
        $this->assertSame('ines@example.com', UserValidator::normaliseEmail('  Ines@Example.COM '));
    }

    // --- password ---

    public function testPasswordOfFourCharactersIsRejected(): void
    {
        $this->assertNotNull($this->validator->passwordError('abcd'));
    }

    public function testPasswordOfFiveCharactersIsAccepted(): void
    {
        $this->assertNull($this->validator->passwordError('abcde'));
    }

    public function testPasswordLongerThan72BytesIsRejected(): void
    {
        $this->assertNotNull($this->validator->passwordError(str_repeat('a', 73)));
        $this->assertNull($this->validator->passwordError(str_repeat('a', 72)));
    }

    // --- other details ---

    #[DataProvider('invalidPostcodes')]
    public function testInvalidPostcodeIsRejected(string $postcode): void
    {
        $this->assertFalse($this->validator->isPostcode($postcode));
    }

    /** @return array<string, array{string}> */
    public static function invalidPostcodes(): array
    {
        return [
            'no dash' => ['4450068'],
            'too short' => ['4450-68'],
            'letters' => ['ABCD-EFG'],
        ];
    }

    public function testValidPostcodeIsAccepted(): void
    {
        $this->assertTrue($this->validator->isPostcode('4150-414'));
    }

    public function testStoreThatDoesNotExistIsRejected(): void
    {
        $input = ['home_store_id' => '99'] + $this->validRegistration();

        $this->assertArrayHasKey('home_store_id', $this->validator->validateRegistration($input, self::STORE_IDS));
    }

    public function testNameLongerThan100CharactersIsRejected(): void
    {
        $input = ['name' => str_repeat('a', 101)] + $this->validRegistration();

        $this->assertArrayHasKey('name', $this->validator->validateDetails($input, self::STORE_IDS));
    }

    // --- Cartão Continente (US-11) ---

    public function testValidCardAndPhoneHaveNoErrors(): void
    {
        $this->assertSame([], $this->validator->validateCard('2720004815162', '+351912345678'));
    }

    public function testCardAndPhoneMayContainSpaces(): void
    {
        $this->assertSame([], $this->validator->validateCard('2720 0048 15162', '+351 912 345 678'));
        $this->assertSame('2720004815162', UserValidator::normaliseCard('2720 0048 15162'));
        $this->assertSame('+351912345678', UserValidator::normalisePhone('+351 912 345 678'));
    }

    #[DataProvider('invalidCards')]
    public function testCardThatIsNot13DigitsIsRejected(string $card): void
    {
        $errors = $this->validator->validateCard($card, '+351912345678');

        $this->assertSame(['card_number'], array_keys($errors));
    }

    /** @return array<string, array{string}> */
    public static function invalidCards(): array
    {
        return [
            '12 digits' => ['272000481516'],
            '14 digits' => ['27200048151623'],
            'letters' => ['27200048151AB'],
            'empty' => [''],
        ];
    }

    public function testCardWithoutPhoneIsRejected(): void
    {
        $errors = $this->validator->validateCard('2720004815162', '');

        $this->assertSame(['phone'], array_keys($errors));
    }

    public function testPhoneWithOtherCountryCodeIsAccepted(): void
    {
        $this->assertSame([], $this->validator->validateCard('2720004815162', '+32 470 12 34 56'));
    }

    #[DataProvider('invalidPhones')]
    public function testPhoneNotInInternationalFormatIsRejected(string $phone): void
    {
        $this->assertSame(['phone'], array_keys($this->validator->validateCard('2720004815162', $phone)));
    }

    /** @return array<string, array{string}> */
    public static function invalidPhones(): array
    {
        return [
            'no plus' => ['912 345 678'],
            'plus not at the start' => ['351+912345678'],
            'too few digits' => ['+351 912'],
            'too many digits' => ['+351 912 345 678 901 2'],
            'letters' => ['+351 91234567A'],
            'country code starting with 0' => ['+0912345678'],
        ];
    }

    /** @return list<string> */
    private function sortedKeys(array $errors): array
    {
        $keys = array_keys($errors);
        sort($keys);

        return $keys;
    }
}
