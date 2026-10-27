<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\AccountService;
use OndeVai\Services\FakeGeocoder;

/**
 * Account rules against the test database, with FakeGeocoder (no network).
 * Seed: fernanda@example.com (no card), ines@example.com (card 2720004815162), password "ondevai".
 */
final class AccountServiceTest extends DatabaseTestCase
{
    private AccountService $accounts;
    private FakeGeocoder $geocoder;
    private UserRepository $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->geocoder = new FakeGeocoder();
        $this->users = new UserRepository($this->db);
        $this->accounts = new AccountService($this->users, new StoreRepository($this->db), $this->geocoder);
    }

    /** @return array<string, string> */
    private function registration(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Rita Lopes',
            'email' => 'rita@example.com',
            'password' => 'secret1',
            'address' => 'Rua Roberto Ivens 100',
            'postcode' => '4450-249',
            'home_store_id' => '1',
        ];
    }

    // --- register ---

    public function testRegisterSavesUserWithLowerCaseEmailAndHashedPassword(): void
    {
        $result = $this->accounts->register($this->registration(['email' => 'Rita@Example.COM']));

        $this->assertTrue($result->ok(), print_r($result->errors, true));
        $user = $this->users->findById($result->userId);
        $this->assertSame('rita@example.com', $user['email']);
        $this->assertNotSame('secret1', $user['password_hash']);
        $this->assertTrue(password_verify('secret1', $user['password_hash']));
    }

    public function testRegisterStoresCoordinatesWhenAddressIsFound(): void
    {
        $result = $this->accounts->register($this->registration());

        $user = $this->users->findById($result->userId);
        $this->assertEqualsWithDelta(FakeGeocoder::LATITUDE, (float) $user['latitude'], 0.000001);
        $this->assertNull($result->notice);
    }

    public function testRegisterWithUnknownAddressSavesUserWithoutCoordinatesAndGivesNotice(): void
    {
        $result = $this->accounts->register($this->registration(['address' => 'Unknown street 1']));

        $this->assertTrue($result->ok());
        $user = $this->users->findById($result->userId);
        $this->assertNull($user['latitude']);
        $this->assertNull($user['longitude']);
        $this->assertStringContainsString('Continente Matosinhos', (string) $result->notice);
    }

    public function testDuplicateEmailIsRefusedEvenInOtherLetterCase(): void
    {
        $result = $this->accounts->register($this->registration(['email' => 'Fernanda@Example.com']));

        $this->assertArrayHasKey('email', $result->errors);
        $this->assertSame(0, $this->geocoder->calls, 'No geocoding for a refused registration');
    }

    public function testInvalidRegistrationSavesNothing(): void
    {
        $before = (int) $this->fetchValue('SELECT count(*) FROM users');

        $result = $this->accounts->register($this->registration(['password' => 'abc']));

        $this->assertArrayHasKey('password', $result->errors);
        $this->assertSame($before, (int) $this->fetchValue('SELECT count(*) FROM users'));
    }

    // --- log in ---

    public function testLoginWithRightPasswordReturnsTheUser(): void
    {
        $user = $this->accounts->authenticate('fernanda@example.com', 'ondevai');

        $this->assertSame(['id' => 1, 'name' => 'Fernanda Costa'], $user);
    }

    public function testLoginIgnoresLetterCaseOfEmail(): void
    {
        $this->assertNotNull($this->accounts->authenticate('  FERNANDA@example.com ', 'ondevai'));
    }

    public function testLoginWithWrongPasswordFails(): void
    {
        $this->assertNull($this->accounts->authenticate('fernanda@example.com', 'wrong-password'));
    }

    public function testLoginWithUnknownEmailFails(): void
    {
        $this->assertNull($this->accounts->authenticate('nobody@example.com', 'ondevai'));
    }

    // --- profile ---

    public function testChangingTheAddressLooksItUpAgain(): void
    {
        $result = $this->accounts->updateProfile(1, [
            'name' => 'Fernanda Costa',
            'address' => 'Unknown street 5',
            'postcode' => '4450-068',
            'home_store_id' => '3',
        ]);

        $this->assertTrue($result->ok());
        $this->assertSame(1, $this->geocoder->calls);
        $user = $this->users->findById(1);
        $this->assertNull($user['latitude']);
        $this->assertSame(3, $user['home_store_id']);
        $this->assertStringContainsString('Continente Bom Dia Cufra (Av. da Boavista)', (string) $result->notice);
    }

    public function testChangingOnlyTheNameKeepsCoordinatesWithoutLookup(): void
    {
        $before = $this->users->findById(1);

        $this->accounts->updateProfile(1, [
            'name' => 'Fernanda M. Costa',
            'address' => $before['address'],
            'postcode' => $before['postcode'],
            'home_store_id' => (string) $before['home_store_id'],
        ]);

        $after = $this->users->findById(1);
        $this->assertSame(0, $this->geocoder->calls);
        $this->assertSame('Fernanda M. Costa', $after['name']);
        $this->assertSame($before['latitude'], $after['latitude']);
    }

    // --- Cartão Continente ---

    public function testLinkingACardSavesItWithoutSpaces(): void
    {
        $result = $this->accounts->linkCard(1, '2720 1111 22223', '+351 913 000 111');

        $this->assertTrue($result->ok());
        $user = $this->users->findById(1);
        $this->assertSame('2720111122223', $user['card_number']);
        $this->assertSame('+351913000111', $user['phone']);
    }

    public function testLinkingACardUsedBySomeoneElseIsRefused(): void
    {
        // Inês (2) already has card 2720004815162
        $result = $this->accounts->linkCard(1, '2720004815162', '+351 913 000 111');

        $this->assertSame(['card_number'], array_keys($result->errors));
        $this->assertNull($this->users->findById(1)['card_number']);
    }

    public function testRelinkingYourOwnCardIsAllowed(): void
    {
        $result = $this->accounts->linkCard(2, '2720004815162', '+351 912 999 999');

        $this->assertTrue($result->ok());
    }

    public function testRemovingACardClearsCardAndPhone(): void
    {
        $this->accounts->removeCard(2);

        $user = $this->users->findById(2);
        $this->assertNull($user['card_number']);
        $this->assertNull($user['phone']);
    }
}
