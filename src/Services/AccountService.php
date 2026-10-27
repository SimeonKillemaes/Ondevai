<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
use PDOException;

/**
 * Account rules: register, log in, change profile, link or remove a card (US-01, US-11).
 */
final class AccountService
{
    private const UNIQUE_VIOLATION = '23505';

    /** Hash of a random password nobody knows; only used to spend the same time on unknown emails. */
    private const DUMMY_HASH = '$2y$10$XzHPRE5MtGXRM8SA.sPUBuFaUZW4s.VPVC2NFskjr.0QZV8AZb5BS';

    public function __construct(
        private readonly UserRepository $users,
        private readonly StoreRepository $stores,
        private readonly Geocoder $geocoder,
        private readonly UserValidator $validator = new UserValidator(),
    ) {
    }

    /**
     * @param array<string, string> $input name, email, password, address, postcode, home_store_id
     */
    public function register(array $input): AccountResult
    {
        $input['email'] = UserValidator::normaliseEmail($input['email'] ?? '');

        $errors = $this->validator->validateRegistration($input, $this->stores->ids());
        if (!isset($errors['email']) && $this->users->findByEmail($input['email']) !== null) {
            $errors['email'] = 'An account with this email address already exists.';
        }
        if ($errors !== []) {
            return new AccountResult($errors);
        }

        $location = $this->geocoder->locate($input['address'], $input['postcode']);

        try {
            $userId = $this->users->create(
                $input['name'],
                $input['email'],
                password_hash($input['password'], PASSWORD_DEFAULT),
                $input['address'],
                $input['postcode'],
                $location,
                (int) $input['home_store_id'],
            );
        } catch (PDOException $exception) {
            // Two registrations with the same email at the same moment: the database refuses the second
            if ($exception->getCode() === self::UNIQUE_VIOLATION) {
                return new AccountResult(['email' => 'An account with this email address already exists.']);
            }
            throw $exception;
        }

        return new AccountResult([], $userId, $this->locationNotice($location, (int) $input['home_store_id']));
    }

    /**
     * Returns the user (id, name) when email and password match, otherwise null.
     * The caller shows one generic message, so nobody can find out which emails exist.
     *
     * @return array{id: int, name: string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $user = $this->users->findByEmail(UserValidator::normaliseEmail($email));

        if ($user === null) {
            // Verify against a dummy hash anyway, so a wrong email takes as long as a wrong password
            password_verify($password, self::DUMMY_HASH);
            return null;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return null;
        }

        return ['id' => (int) $user['id'], 'name' => $user['name']];
    }

    /**
     * Name, address, postcode and usual Continente. The address is looked up again
     * only when street or postcode changed.
     *
     * @param array<string, string> $input name, address, postcode, home_store_id
     */
    public function updateProfile(int $userId, array $input): AccountResult
    {
        $errors = $this->validator->validateDetails($input, $this->stores->ids());
        if ($errors !== []) {
            return new AccountResult($errors);
        }

        $current = $this->users->findById($userId);
        if ($current === null) {
            return new AccountResult(['name' => 'Your account could not be found.']);
        }

        $addressChanged = $input['address'] !== $current['address'] || $input['postcode'] !== $current['postcode'];
        if ($addressChanged) {
            $location = $this->geocoder->locate($input['address'], $input['postcode']);
        } else {
            $location = $current['latitude'] === null
                ? null
                : new Coordinates((float) $current['latitude'], (float) $current['longitude']);
        }

        $this->users->updateProfile(
            $userId,
            $input['name'],
            $input['address'],
            $input['postcode'],
            $location,
            (int) $input['home_store_id'],
        );

        $notice = $addressChanged ? $this->locationNotice($location, (int) $input['home_store_id']) : null;

        return new AccountResult([], $userId, $notice);
    }

    /** One card per account, one account per card (US-11). */
    public function linkCard(int $userId, string $cardNumber, string $phone): AccountResult
    {
        $errors = $this->validator->validateCard($cardNumber, $phone);
        if ($errors !== []) {
            return new AccountResult($errors);
        }

        $cardNumber = UserValidator::normaliseCard($cardNumber);
        $phone = UserValidator::normalisePhone($phone);

        if ($this->users->cardInUseByOther($cardNumber, $userId)) {
            return new AccountResult(['card_number' => 'This card is already linked to another account.']);
        }

        try {
            $this->users->setCard($userId, $cardNumber, $phone);
        } catch (PDOException $exception) {
            if ($exception->getCode() === self::UNIQUE_VIOLATION) {
                return new AccountResult(['card_number' => 'This card is already linked to another account.']);
            }
            throw $exception;
        }

        return new AccountResult([], $userId);
    }

    public function removeCard(int $userId): void
    {
        $this->users->removeCard($userId);
    }

    /** Message for the user when the address was not found on the map. */
    private function locationNotice(?Coordinates $location, int $homeStoreId): ?string
    {
        if ($location !== null) {
            return null;
        }

        $store = $this->stores->findById($homeStoreId);

        return sprintf(
            'We could not find your address on the map, so we use %s as your location for now. '
            . 'You can correct your address on your profile.',
            $store['name'] ?? 'your usual Continente'
        );
    }
}
