<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Services\DistillClient;
use OndeVai\Tests\Support\DistillFixtures;

/**
 * Contract 4.1 (US-34) with the fake Distill: the body OndeVai sends, the saved session, every refusal,
 * and the return page. Never calls the real Distill.
 */
final class GuestSessionServiceTest extends DatabaseTestCase
{
    use DistillFixtures;

    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->removeFakeDirectory();
    }

    public function testTheBodyHasEveryAcceptedRequestInTheShapeOfTheContractExample(): void
    {
        $first = $this->acceptedRequest();
        $second = $this->acceptedRequest();

        $result = $this->guestSessionService($this->db, $this->fakeClient())->start(self::PEDRO, $first['id']);

        $this->assertNull($result['error']);
        $call = $this->fakeCalls()[0];
        $this->assertSame('pedro@example.com', $call['actingUser'], 'X-Acting-User is the helper');
        $this->assertSame(self::BASE_URL . '/deliveries/' . $first['id'], $call['body']['returnUrl'], 'the task page, no query string');

        $example = json_decode((string) file_get_contents(self::EXAMPLES . '/guest-session-request.json'), true);
        $this->assertSame(array_keys($example), array_keys($call['body']));
        $codes = array_column($call['body']['requests'], 'code');
        $this->assertContains($first['code'], $codes);
        $this->assertContains($second['code'], $codes, 'every request the helper has accepted');
        foreach ($call['body']['requests'] as $request) {
            foreach ($example['requests'][0] as $field => $value) {
                $this->assertArrayHasKey($field, $request, $field);
                $this->assertSame(gettype($value), gettype($request[$field]), $field);
            }
            foreach ($example['requests'][0]['items'][0] as $field => $value) {
                $this->assertArrayHasKey($field, $request['items'][0], "items.$field");
            }
        }
    }

    public function testAtMostTenRequestsAreSentAndSavedWithTheTaskPageFirst(): void
    {
        // 12 new accepted requests, newer than any in the demo data; the task page is the oldest of them
        $requests = [];
        for ($i = 0; $i < 12; $i++) {
            $requests[$i] = $this->acceptedRequest();
            $this->execute("UPDATE assignments SET accepted_at = now() + make_interval(mins => :i) WHERE request_id = :r", ['i' => $i + 1, 'r' => $requests[$i]['id']]);
        }
        $taskPage = $requests[0];

        $result = $this->guestSessionService($this->db, $this->fakeClient())->start(self::PEDRO, $taskPage['id']);

        $this->assertNull($result['error']);
        $codes = array_column($this->fakeCalls()[0]['body']['requests'], 'code');
        $this->assertSame(10, count($codes), 'Distill refuses more than 10 (contract 4.1)');
        $this->assertSame($taskPage['code'], $codes[0], 'the task page first, even though it is the oldest');
        $expected = array_map(fn (int $i): string => $requests[$i]['code'], [11, 10, 9, 8, 7, 6, 5, 4, 3]);
        $this->assertSame($expected, array_slice($codes, 1), 'then the 9 most recently accepted');

        $sessionId = substr((string) $result['url'], strrpos((string) $result['url'], '/') + 1);
        $this->assertSame(10, (int) $this->fetchValue(
            'SELECT count(*) FROM guest_session_requests l JOIN guest_sessions s ON s.id = l.guest_session_id WHERE s.session_id = :s',
            ['s' => $sessionId]
        ), 'only the requests that were sent belong to the session');
    }

    public function testOn201TheSessionIsSavedWithItsRequestsAndTheHelperIsSentToTheLink(): void
    {
        $request = $this->acceptedRequest();
        $this->execute("INSERT INTO request_receipt_checks (request_id, refusal_code, refused_at) VALUES (:id, 'purchased_before_acceptance', now())", ['id' => $request['id']]);

        $result = $this->guestSessionService($this->db, $this->fakeClient())->start(self::PEDRO, $request['id']);

        $this->assertStringStartsWith(self::BASE_URL . '/dev/fake-distill/guest/gs_fake_', (string) $result['url']);
        $sessionId = substr((string) $result['url'], strrpos((string) $result['url'], '/') + 1);
        $this->assertSame(self::PEDRO, (int) $this->fetchValue('SELECT helper_id FROM guest_sessions WHERE session_id = :s', ['s' => $sessionId]));
        $this->assertSame(10, (int) $this->fetchValue('SELECT session_minutes FROM guest_sessions WHERE session_id = :s', ['s' => $sessionId]));
        $this->assertSame(1, (int) $this->fetchValue(
            'SELECT count(*) FROM guest_session_requests l JOIN guest_sessions s ON s.id = l.guest_session_id WHERE s.session_id = :s AND l.request_id = :r',
            ['s' => $sessionId, 'r' => $request['id']]
        ));
        $this->assertNull($this->fetchValue('SELECT refusal_code FROM request_receipt_checks WHERE request_id = :id', ['id' => $request['id']]), 'a new session starts clean');
    }

    public function testEveryRefusalKeepsTheHelperOnThePageWithItsMessageAndSavesNothing(): void
    {
        $request = $this->acceptedRequest();
        $cases = [
            'reading_limit_reached' => "You have used today's 20 receipt readings. Report the payment instead.",
            'partner_limit_reached' => 'Receipt reading is not available for the rest of today. Report the payment instead.',
            'unavailable' => 'Distill is not available right now. Try again, or report the payment instead.',
            'invalid_body' => 'Something went wrong on our side. Report the payment instead.',
            'invalid_key' => 'Something went wrong on our side. Report the payment instead.',
        ];
        foreach ($cases as $code => $message) {
            $this->scenario(['guestSession' => $code]);

            $this->assertSame(['url' => null, 'error' => $message], $this->guestSessionService($this->db, $this->fakeClient())->start(self::PEDRO, $request['id']), $code);
        }
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM guest_sessions'));
    }

    public function testALinkToAnotherSiteIsRefused(): void
    {
        $request = $this->acceptedRequest();
        $elsewhere = new class implements DistillClient {
            public function createGuestSession(string $helperEmail, string $returnUrl, array $requests): array
            {
                return ['sessionId' => 'gs_evil', 'url' => 'https://evil.example/guest/x', 'linkExpiresAt' => '2026-12-12T18:32:00+00:00', 'sessionMinutes' => 10];
            }

            public function fetchRequestLines(string $helperEmail, string $code, int $timeoutSeconds): array
            {
                return ['code' => $code, 'status' => 'none', 'sessionId' => null, 'sentAt' => null];
            }
        };
        $errorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $result = $this->guestSessionService($this->db, $elsewhere, 'https://distill-ma7f.vercel.app')->start(self::PEDRO, $request['id']);
        ini_set('error_log', (string) $errorLog);

        $this->assertSame(['url' => null, 'error' => 'Something went wrong on our side. Report the payment instead.'], $result);
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM guest_sessions'));
    }

    public function testOnlyTheHelperOfAnAcceptedRequestCanStartOne(): void
    {
        $request = $this->acceptedRequest();
        $service = $this->guestSessionService($this->db, $this->fakeClient());

        $this->assertNotNull($service->start(self::JOANA, $request['id'])['error'], 'the requester');
        $this->execute("UPDATE requests SET status = 'bought' WHERE id = :id", ['id' => $request['id']]);
        $this->assertNotNull($service->start(self::PEDRO, $request['id'])['error'], 'no longer accepted');
        $this->assertSame([], $this->fakeCalls(), 'Distill was never called');
    }

    public function testTheReturnPageIgnoresUnknownResultsAndSessionsThatAreNotThisHelpersOrThisRequests(): void
    {
        $request = $this->acceptedRequest();
        $other = $this->acceptedRequest();
        $service = $this->guestSessionService($this->db, $this->fakeClient());
        $sessionId = $this->startedSession($service, $request['id']);

        $this->assertNull($service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', $sessionId, 'bought'), 'unknown result');
        $this->assertNull($service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', 'gs_unknown', 'expired'), 'unknown session');
        $this->assertNull($service->handleReturn(self::JOANA, $request['id'], 'accepted', 'Joana', $sessionId, 'expired'), 'another user');
        $this->execute('DELETE FROM guest_session_requests WHERE request_id = :id', ['id' => $other['id']]);
        $this->assertNull($service->handleReturn(self::PEDRO, $other['id'], 'accepted', 'Joana', $sessionId, 'expired'), 'a request the session does not cover');
        $this->assertNull($this->fetchValue('SELECT last_result FROM guest_sessions WHERE session_id = :s', ['s' => $sessionId]));
    }

    public function testOneMessagePerResult(): void
    {
        $request = $this->acceptedRequest();
        $service = $this->guestSessionService($this->db, $this->fakeClient());
        $sessionId = $this->startedSession($service, $request['id']);

        $this->assertSame(['notice', 'Your 10 minutes ran out. Nothing was saved.'], $service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', $sessionId, 'expired'));
        $this->assertSame('expired', $this->fetchValue('SELECT last_result FROM guest_sessions WHERE session_id = :s', ['s' => $sessionId]));
        $this->assertSame(['notice', 'You left Distill before sending. Nothing was sent.'], $service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', $sessionId, 'cancelled'));

        $this->execute("INSERT INTO request_receipt_checks (request_id, refusal_code, refused_at) VALUES (:id, 'purchased_before_acceptance', now())", ['id' => $request['id']]);
        $panel = $this->lookupService($this->db, $this->fakeClient())->panel($request['id'], 'accepted', 'Joana');
        $this->assertSame(['The receipt is from before you accepted the request.', 'Upload the receipt of this shopping trip, or report the payment instead.'], [$panel['refusal'], $panel['refusalTodo']], 'the card shows the reason');
        $this->assertSame(
            ['error', 'OndeVai did not accept the receipt. See why in the Receipt card below.'],
            $service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', $sessionId, 'not_accepted')
        );
    }

    public function testSentIsNeverTrustedOnItsOwn(): void
    {
        // Distill says "sent" but nothing arrived and the lookup has nothing either: waiting, still accepted
        $request = $this->acceptedRequest();
        $service = $this->guestSessionService($this->db, $this->fakeClient());
        $sessionId = $this->startedSession($service, $request['id']);

        $this->assertSame(['notice', 'Waiting for the receipt from Distill. Use Check again in a moment.'], $service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', $sessionId, 'sent'));
        $this->assertSame('accepted', $this->requestStatus($request['id']));
        $this->assertSame('fetchRequestLines', $this->fakeCalls()[1]['call'], 'OndeVai looked it up');
        $this->assertTrue($this->lookupService($this->db, $this->fakeClient())->panel($request['id'], 'accepted', 'Joana')['waiting']);
    }

    public function testSentWithALostPutIsRecoveredByTheLookup(): void
    {
        $request = $this->acceptedRequest();
        $this->scenario(['lines' => [$request['code'] => 'sent'], 'matches' => [$request['code'] => $this->guestMatch($request)]]);
        $service = $this->guestSessionService($this->db, $this->fakeClient());
        $sessionId = $this->startedSession($service, $request['id']);

        $this->assertSame(['success', 'Receipt received. Distill checked the amount.'], $service->handleReturn(self::PEDRO, $request['id'], 'accepted', 'Joana', $sessionId, 'sent'));
        $this->assertSame('bought', $this->requestStatus($request['id']));
    }

    public function testSentAfterThePutArrivedSaysReceivedWithoutAskingAgain(): void
    {
        $request = $this->acceptedRequest();
        $service = $this->guestSessionService($this->db, $this->fakeClient());
        $sessionId = $this->startedSession($service, $request['id']);
        $this->receiptMatchService($this->db)->match(new \OndeVai\Api\ActingUser('pedro@example.com', self::PEDRO, 'pedro@example.com', false), $request['code'], $this->guestMatch($request));

        $this->assertSame(['success', 'Receipt received. Distill checked the amount.'], $service->handleReturn(self::PEDRO, $request['id'], 'bought', 'Joana', $sessionId, 'sent'));
        $this->assertCount(1, $this->fakeCalls(), 'only the session, no lookup');
    }

    private function startedSession(\OndeVai\Services\GuestSessionService $service, int $requestId): string
    {
        $url = (string) $service->start(self::PEDRO, $requestId)['url'];

        return substr($url, strrpos($url, '/') + 1);
    }
}
