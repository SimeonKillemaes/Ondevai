<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Validation rules for accounts (US-01, US-11). Pure functions: no database,
 * so they are easy to unit test. Each validate method returns
 * ['field' => 'message'] with one entry per invalid field.
 */
final class UserValidator
{
    public const PASSWORD_MIN = 5;
    public const PASSWORD_MAX = 72; // bcrypt ignores everything after 72 bytes
    public const NAME_MAX = 100;
    public const ADDRESS_MAX = 200;

    /**
     * @param array<string, string> $input name, email, password, address, postcode, home_store_id
     * @param list<int> $storeIds ids of the stores that can be chosen
     * @return array<string, string>
     */
    public function validateRegistration(array $input, array $storeIds): array
    {
        $errors = $this->validateDetails($input, $storeIds);

        $emailError = $this->emailError($input['email'] ?? '');
        if ($emailError !== null) {
            $errors['email'] = $emailError;
        }

        $passwordError = $this->passwordError($input['password'] ?? '');
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        }

        return $errors;
    }

    /**
     * The fields that can also be changed on the profile page.
     *
     * @param array<string, string> $input name, address, postcode, home_store_id
     * @param list<int> $storeIds
     * @return array<string, string>
     */
    public function validateDetails(array $input, array $storeIds): array
    {
        $errors = [];
        $name = $input['name'] ?? '';
        $address = $input['address'] ?? '';
        $storeId = $input['home_store_id'] ?? '';

        if ($name === '') {
            $errors['name'] = 'Enter your name.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Use at most ' . self::NAME_MAX . ' characters.';
        }

        if ($address === '') {
            $errors['address'] = 'Enter your street and house number.';
        } elseif (mb_strlen($address) > self::ADDRESS_MAX) {
            $errors['address'] = 'Use at most ' . self::ADDRESS_MAX . ' characters.';
        }

        if (!$this->isPostcode($input['postcode'] ?? '')) {
            $errors['postcode'] = 'Enter a Portuguese postcode, for example 4450-068.';
        }

        if (!ctype_digit($storeId) || !in_array((int) $storeId, $storeIds, true)) {
            $errors['home_store_id'] = 'Choose your usual Continente.';
        }

        return $errors;
    }

    /**
     * @return array<string, string> card_number and/or phone
     */
    public function validateCard(string $cardNumber, string $phone): array
    {
        $errors = [];

        if (!preg_match('/^\d{13}$/', self::normaliseCard($cardNumber))) {
            $errors['card_number'] = 'A Cartão Continente number has 13 digits.';
        }

        if ($phone === '') {
            $errors['phone'] = 'Enter your phone number; it is required with a card.';
        } elseif (!preg_match('/^\+[1-9]\d{7,14}$/', self::normalisePhone($phone))) {
            // International format: + country code and number, 8 to 15 digits in total
            $errors['phone'] = 'Start with + and the country code, for example +351 912 345 678.';
        }

        return $errors;
    }

    public function emailError(string $email): ?string
    {
        if ($email === '') {
            return 'Enter your email address.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'Enter a valid email address, for example name@example.com.';
        }

        return null;
    }

    public function passwordError(string $password): ?string
    {
        if (strlen($password) < self::PASSWORD_MIN) {
            return 'Use at least ' . self::PASSWORD_MIN . ' characters.';
        }
        if (strlen($password) > self::PASSWORD_MAX) {
            return 'Use at most ' . self::PASSWORD_MAX . ' characters.';
        }

        return null;
    }

    public function isPostcode(string $postcode): bool
    {
        return preg_match('/^\d{4}-\d{3}$/', $postcode) === 1;
    }

    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** "2720 0048 15162" → "2720004815162" */
    public static function normaliseCard(string $cardNumber): string
    {
        return preg_replace('/[\s-]+/', '', $cardNumber) ?? '';
    }

    /** "+351 912 345 678" → "+351912345678" */
    public static function normalisePhone(string $phone): string
    {
        return preg_replace('/\s+/', '', $phone) ?? '';
    }
}
