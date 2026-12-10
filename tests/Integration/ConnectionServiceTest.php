<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Core\Clock;
use OndeVai\Repositories\ConnectCodeRepository;
use OndeVai\Repositories\ConnectionRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\ConnectionService;
use OndeVai\Tests\Support\FixedClock;

/** US-29 / US-30 against the test database: one-time codes and connections. */
final class ConnectionServiceTest extends DatabaseTestCase
{
    private const PEDRO = 7; // seed user pedro@example.com, "Pedro Oliveira"
    private const ANA = 8;
    private const STATE = 'st-4f9a2c71e8';
    private const RETURN_URL = 'https://distill-ma7f.vercel.app/connect/ondevai/callback';
    private const NOW = '2026-12-12 18:00:00';

    public function testAConfirmedCodeWorksOnceAndCreatesTheConnection(): void
    {
        $code = $this->service()->createCode(self::PEDRO, self::STATE, self::RETURN_URL);

        $result = $this->service()->exchange($code);

        $this->assertNotNull($result);
        $this->assertSame(['connectionId', 'ondevaiEmail', 'firstName'], array_keys($result));
        $this->assertMatchesRegularExpression('/^con_[0-9a-f]{16}$/', $result['connectionId']);
        $this->assertSame('pedro@example.com', $result['ondevaiEmail']);
        $this->assertSame('Pedro', $result['firstName']);
        $this->assertTrue($this->connections()->existsForUser(self::PEDRO));
    }

    public function testAReusedCodeIsRefusedAndChangesNothing(): void
    {
        $code = $this->service()->createCode(self::PEDRO, self::STATE, self::RETURN_URL);
        $first = $this->service()->exchange($code);

        $this->assertNull($this->service()->exchange($code));
        $this->assertSame($first['connectionId'], $this->connections()->findForUser(self::PEDRO)['connection_id']);
    }

    public function testACodeOlderThanFiveMinutesIsRefused(): void
    {
        $code = $this->service()->createCode(self::PEDRO, self::STATE, self::RETURN_URL);

        $this->assertNull($this->service('2026-12-12 18:05:00')->exchange($code), 'exactly 5 minutes is too late');
        $this->assertFalse($this->connections()->existsForUser(self::PEDRO));
    }

    public function testACodeIsStillValidJustBeforeFiveMinutes(): void
    {
        $code = $this->service()->createCode(self::PEDRO, self::STATE, self::RETURN_URL);

        $this->assertNotNull($this->service('2026-12-12 18:04:59')->exchange($code));
    }

    public function testAnUnknownCodeIsRefused(): void
    {
        $this->assertNull($this->service()->exchange('ThisCodeWasNeverMade'));
        $this->assertNull($this->service()->exchange(''));
    }

    public function testOnlyTheHashOfTheCodeIsStoredWithUserStateAndReturnUrl(): void
    {
        $code = $this->service()->createCode(self::PEDRO, self::STATE, self::RETURN_URL);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{16}$/', $code);
        $row = $this->db->query('SELECT * FROM distill_connect_codes ORDER BY id DESC LIMIT 1')->fetch();
        $this->assertSame(hash('sha256', $code), $row['code_hash']);
        $this->assertSame([self::PEDRO, self::STATE, self::RETURN_URL], [(int) $row['user_id'], $row['state'], $row['return_url']]);
        $this->assertSame(0, (int) $this->db->query("SELECT count(*) FROM distill_connect_codes t WHERE t::text LIKE '%$code%'")->fetchColumn());
    }

    public function testConnectingAgainReplacesTheOldConnection(): void
    {
        $old = $this->connect(self::PEDRO);
        $new = $this->connect(self::PEDRO);

        $this->assertNotSame($old, $new);
        $this->assertSame(1, (int) $this->db->query('SELECT count(*) FROM distill_connections WHERE user_id = ' . self::PEDRO)->fetchColumn());
        $this->assertSame($new, $this->connections()->findForUser(self::PEDRO)['connection_id']);
    }

    public function testDeleteRemovesTheConnectionAndAnUnknownIdIsFine(): void
    {
        $pedro = $this->connect(self::PEDRO);
        $this->connect(self::ANA);

        $this->service()->disconnect($pedro);
        $this->service()->disconnect($pedro);            // again: no error
        $this->service()->disconnect('con_doesnotexist'); // unknown: no error

        $this->assertFalse($this->connections()->existsForUser(self::PEDRO));
        $this->assertTrue($this->connections()->existsForUser(self::ANA), 'other connections stay');
    }

    public function testDisconnectingFromTheProfileEndsTheConnection(): void
    {
        $this->connect(self::PEDRO);

        $this->assertTrue($this->service()->disconnectUser(self::PEDRO));
        $this->assertFalse($this->connections()->existsForUser(self::PEDRO));
        $this->assertNull($this->service()->connectionFor(self::PEDRO));
        $this->assertFalse($this->service()->disconnectUser(self::PEDRO), 'nothing left to disconnect');
    }

    private function connect(int $userId): string
    {
        return $this->service()->exchange($this->service()->createCode($userId, self::STATE, self::RETURN_URL))['connectionId'];
    }

    private function service(string $now = self::NOW): ConnectionService
    {
        return new ConnectionService(
            $this->db,
            new ConnectCodeRepository($this->db),
            $this->connections(),
            new UserRepository($this->db),
            new FixedClock($now),
        );
    }

    private function connections(): ConnectionRepository
    {
        return new ConnectionRepository($this->db);
    }
}
