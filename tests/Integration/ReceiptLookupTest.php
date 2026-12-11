<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Services\DistillClient;
use OndeVai\Services\DistillException;
use OndeVai\Services\ReceiptLookupService;
use OndeVai\Tests\Support\DistillFixtures;
use RuntimeException;

/**
 * Contract 4.2 (US-35) with the fake Distill: the 30-second limit, X-Acting-User, every answer, and a
 * "sent" answer applied through the same service as PUT 3.2. Never calls the real Distill.
 */
final class ReceiptLookupTest extends DatabaseTestCase
{
    use DistillFixtures;

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->removeFakeDirectory();
    }

    public function testWithoutDistillConfiguredNothingIsAsked(): void
    {
        $request = $this->acceptedRequest();

        $this->assertSame('not_configured', $this->lookupService($this->db, null)->lookup($request['id'], 5)['outcome']);
        $this->assertSame(false, $this->lookupService($this->db, null)->panel($request['id'], 'accepted', 'Joana')['configured']);
    }

    public function testOnlyAnAcceptedRequestIsLookedUpAndTheActingUserIsAlwaysTheHelper(): void
    {
        $request = $this->acceptedRequest();
        $this->assertSame('none', $this->lookupService($this->db, $this->fakeClient())->lookup($request['id'], 5)['outcome']);

        $this->execute("UPDATE requests SET status = 'bought' WHERE id = :id", ['id' => $request['id']]);
        $this->execute('UPDATE request_receipt_checks SET last_lookup_at = NULL WHERE request_id = :id', ['id' => $request['id']]);
        $this->assertSame('not_accepted', $this->lookupService($this->db, $this->fakeClient())->lookup($request['id'], 5)['outcome']);

        $calls = $this->fakeCalls();
        $this->assertCount(1, $calls, 'no call for a bought request');
        $this->assertSame(['pedro@example.com', $request['code'], 5], [$calls[0]['actingUser'], $calls[0]['code'], $calls[0]['timeout']]);
    }

    public function testAtMostOneLookupPerRequestEvery30Seconds(): void
    {
        $request = $this->acceptedRequest();
        $other = $this->acceptedRequest();
        $service = $this->lookupService($this->db, $this->fakeClient());

        $this->assertSame('none', $service->lookup($request['id'], 5)['outcome']);
        $this->assertSame('throttled', $service->lookup($request['id'], 30)['outcome'], 'also Check again');
        $this->assertSame('none', $service->lookup($other['id'], 5)['outcome'], 'per request');

        $this->execute("UPDATE request_receipt_checks SET last_lookup_at = now() - interval '29 seconds' WHERE request_id = :id", ['id' => $request['id']]);
        $this->assertSame('throttled', $service->lookup($request['id'], 5)['outcome']);
        $this->execute("UPDATE request_receipt_checks SET last_lookup_at = now() - interval '30 seconds' WHERE request_id = :id", ['id' => $request['id']]);
        $this->assertSame('none', $service->lookup($request['id'], 5)['outcome']);

        $this->assertCount(3, $this->fakeCalls());
    }

    public function testInProgressShowsTheWaitingStateAndExpiredOffersUploadAgain(): void
    {
        $waiting = $this->acceptedRequest();
        $expired = $this->acceptedRequest();
        $this->scenario(['lines' => [$waiting['code'] => 'in_progress', $expired['code'] => 'expired']]);
        $service = $this->lookupService($this->db, $this->fakeClient());

        $this->assertSame('in_progress', $service->lookup($waiting['id'], 5)['outcome']);
        $this->assertSame('expired', $service->lookup($expired['id'], 5)['outcome']);

        $this->assertSame([true, false], $this->panelFlags($service, $waiting['id']));
        $this->assertSame([false, true], $this->panelFlags($service, $expired['id']));
    }

    public function testASentAnswerIsAppliedLikeAPutAndNeverCountedTwice(): void
    {
        $request = $this->acceptedRequest();
        $match = $this->guestMatch($request);
        $this->scenario(['lines' => [$request['code'] => 'sent'], 'matches' => [$request['code'] => $match]]);
        $service = $this->lookupService($this->db, $this->fakeClient());

        $this->assertSame('matched', $service->lookup($request['id'], 5)['outcome']);
        $this->assertSame('bought', $this->requestStatus($request['id']));
        $this->assertSame([true, 'distill_receipt', '12.98'], $this->verification($request['id']));

        // the same send again (a later lookup, or the PUT arriving late): no second match
        $this->execute("UPDATE requests SET status = 'accepted' WHERE id = :id", ['id' => $request['id']]);
        $this->execute('UPDATE request_receipt_checks SET last_lookup_at = NULL WHERE request_id = :id', ['id' => $request['id']]);
        $this->assertSame('matched', $service->lookup($request['id'], 5)['outcome']);
        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM receipt_matches WHERE request_id = :id', ['id' => $request['id']]));
        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM receipt_match_lines l JOIN receipt_matches m ON m.id = l.receipt_match_id WHERE m.request_id = :id', ['id' => $request['id']]));
    }

    public function testARefusedSendKeepsTheRequestAcceptedAndTheHelperSeesWhy(): void
    {
        $request = $this->acceptedRequest();
        $this->scenario(['lines' => [$request['code'] => 'sent'], 'matches' => [$request['code'] => $this->guestMatch($request, beforeAcceptance: true)]]);
        $service = $this->lookupService($this->db, $this->fakeClient());

        $this->assertSame(['outcome' => 'refused', 'refusal' => 'purchased_before_acceptance'], $service->lookup($request['id'], 5));
        $this->assertSame('accepted', $this->requestStatus($request['id']));
        $this->assertSame('The receipt is from before you accepted the request.', $service->panel($request['id'], 'accepted', 'Joana')['refusal']);

        [$type, $message] = ReceiptLookupService::message(['outcome' => 'refused', 'refusal' => 'purchased_before_acceptance'], true, 'Joana');
        $this->assertSame('error', $type);
        $this->assertStringContainsString('The receipt is from before you accepted the request. Upload the receipt of this shopping trip', $message);
        $this->assertStringNotContainsString('before you accepted', ReceiptLookupService::message(['outcome' => 'refused', 'refusal' => 'purchased_before_acceptance'], false, '')[1], 'the requester gets a general message');
    }

    public function testAMatchNotInTheContractsShapeIsNotApplied(): void
    {
        $request = $this->acceptedRequest();
        $broken = $this->guestMatch($request);
        unset($broken['totalCents']);
        $this->scenario(['lines' => [$request['code'] => 'sent'], 'matches' => [$request['code'] => $broken]]);

        $errorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $result = $this->lookupService($this->db, $this->fakeClient())->lookup($request['id'], 5);
        ini_set('error_log', (string) $errorLog);

        $this->assertSame('unavailable', $result['outcome']);
        $this->assertSame('accepted', $this->requestStatus($request['id']));
    }

    public function testWhenDistillFailsThePageStillLoads(): void
    {
        $request = $this->acceptedRequest();
        $this->scenario(['lines' => [$request['code'] => 'unavailable']]);
        $this->assertSame('unavailable', $this->lookupService($this->db, $this->fakeClient())->lookup($request['id'], 5)['outcome']);

        // even a client that breaks in an unexpected way: lookupQuietly never throws
        $broken = new class implements DistillClient {
            public function createGuestSession(string $helperEmail, string $returnUrl, array $requests): array
            {
                throw new DistillException('unavailable', 503);
            }

            public function fetchRequestLines(string $helperEmail, string $code, int $timeoutSeconds): array
            {
                throw new RuntimeException('network library crashed');
            }
        };
        $other = $this->acceptedRequest();
        $errorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $result = $this->lookupService($this->db, $broken)->lookupQuietly($other['id'], 5);
        ini_set('error_log', (string) $errorLog);
        $this->assertSame('unavailable', $result['outcome']);
    }

    public function testAPutRefusalAboutTheReceiptIsRememberedButOtherRefusalsAreNot(): void
    {
        $request = $this->acceptedRequest();
        $service = $this->receiptMatchService($this->db);
        $pedro = new \OndeVai\Api\ActingUser('pedro@example.com', self::PEDRO, 'pedro@example.com', false);
        $rui = new \OndeVai\Api\ActingUser('rui@example.com', 3, 'rui@example.com', false);

        foreach ([[$rui, $request['code']], [$pedro, 'NOSUCH01']] as [$actingUser, $code]) {
            try {
                $service->match($actingUser, $code, $this->guestMatch($request));
                $this->fail('expected a refusal');
            } catch (\OndeVai\Api\ApiException) {
            }
        }
        $this->assertFalse($this->fetchValue('SELECT refusal_code FROM request_receipt_checks WHERE request_id = :id', ['id' => $request['id']]), 'not_the_helper is not saved');

        try {
            $service->match($pedro, $request['code'], $this->guestMatch($request, beforeAcceptance: true));
        } catch (\OndeVai\Api\ApiException) {
        }
        $this->assertSame('purchased_before_acceptance', $this->fetchValue('SELECT refusal_code FROM request_receipt_checks WHERE request_id = :id', ['id' => $request['id']]));
    }

    /** @return array{0: bool, 1: bool} waiting, expired */
    private function panelFlags(ReceiptLookupService $service, int $requestId): array
    {
        $panel = $service->panel($requestId, 'accepted', 'Joana');

        return [$panel['waiting'], $panel['expired']];
    }

    /** @return array{0: bool, 1: ?string, 2: string} */
    private function verification(int $requestId): array
    {
        $statement = $this->db->prepare('SELECT amount_verified, verified_by, amount FROM assignments WHERE request_id = :id');
        $statement->execute(['id' => $requestId]);
        $row = $statement->fetch();

        return [(bool) $row['amount_verified'], $row['verified_by'], (string) $row['amount']];
    }
}
