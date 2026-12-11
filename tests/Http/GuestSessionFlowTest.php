<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/**
 * Integration step 6 through the real app: "Upload receipt" (4.1), the fake Distill guest page, the return
 * page, "Check again" (4.2). Own test server (port 8017) with DISTILL_CLIENT=fake: never the real Distill.
 *
 * Each test makes its own accepted request of Joana's with Rui as helper (Rui has no other accepted
 * request in the demo data, so a session covers only the test's requests).
 */
final class GuestSessionFlowTest extends HttpTestCase
{
    private const PORT_GUEST = 8017;
    private const PORT_PRODUCTION = 8018;
    private const RUI = 3;
    private const JOANA = 11;
    private const FOZ = 7;

    private static string $url;
    private static string $fakeDirectory;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass(); // fresh schema and demo data on the test branch

        self::$fakeDirectory = sys_get_temp_dir() . '/ondevai-fake-http-' . bin2hex(random_bytes(4));
        mkdir(self::$fakeDirectory);
        self::$url = TestServer::start(self::PORT_GUEST, [
            'DATABASE_URL' => self::testDatabaseUrl(),
            'APP_ENV' => 'test',
            'GEOCODER' => 'fake',
            'DISTILL_CLIENT' => 'fake',
            'DISTILL_FAKE_DIR' => self::$fakeDirectory,
            'APP_BASE_URL' => 'http://127.0.0.1:' . self::PORT_GUEST,
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$fakeDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir(self::$fakeDirectory);
    }

    protected function setUp(): void
    {
        @unlink(self::$fakeDirectory . '/scenario.json');
        // other tests' requests are finished, so each session covers only this test's request
        $this->fetchValue("UPDATE requests SET status = 'cancelled', cancel_reason = 'by_requester' WHERE status = 'accepted' AND id IN (SELECT request_id FROM assignments WHERE helper_id = :rui) RETURNING 1", ['rui' => self::RUI]);
    }

    public function testUploadSendOnTheFakePageAndTheReceiptIsReceived(): void
    {
        $id = $this->acceptedRequest();
        $rui = $this->user('rui@example.com');

        $this->assertStringContainsString('Upload receipt', $rui->get("/deliveries/$id")->body);

        $upload = $rui->post("/deliveries/$id/receipt-upload");
        $this->assertSame(303, $upload->status);
        $fakePage = $this->path((string) $upload->location());
        $this->assertStringStartsWith('/dev/fake-distill/guest/gs_fake_', $fakePage);
        $sessionId = substr($fakePage, strlen('/dev/fake-distill/guest/'));

        $page = $rui->get($fakePage);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Fake Distill – development only', $page->body);

        $back = $rui->post($fakePage, ['action' => 'send']);
        $this->assertSame(303, $back->status);
        $this->assertSame("/deliveries/$id?sessionId=$sessionId&result=sent", $this->path((string) $back->location()));

        $returnPage = $rui->get("/deliveries/$id?sessionId=$sessionId&result=sent");
        $this->assertSame(303, $returnPage->status);
        $this->assertSame("/deliveries/$id", $returnPage->location(), 'the clean address');

        $task = $rui->get("/deliveries/$id");
        $this->assertStringContainsString('Receipt received', $task->body);
        $this->assertStringContainsString('receipt checked by Distill', $task->body);
        $this->assertSame('bought', $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $id]));

        $requester = $this->user('joana@example.com')->get("/requests/$id");
        $this->assertStringContainsString('receipt checked by Distill', $requester->body);
        $this->assertStringNotContainsString('Upload receipt', $task->body, 'no upload once bought');
    }

    public function testARefusedReceiptShowsTheReasonToTheHelper(): void
    {
        $id = $this->acceptedRequest();
        $rui = $this->user('rui@example.com');
        $fakePage = $this->path((string) $rui->post("/deliveries/$id/receipt-upload")->location());

        $back = $rui->post($fakePage, ['action' => 'not_accepted']);
        $this->assertStringEndsWith('result=not_accepted', (string) $back->location());
        $rui->get($this->path((string) $back->location()));

        $task = $rui->get("/deliveries/$id")->body;
        $this->assertStringContainsString('OndeVai did not accept the receipt. The receipt is from before you accepted the request.', $task);
        $this->assertStringContainsString('Upload receipt', $task, 'upload again');
        $this->assertSame('accepted', $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $id]));
    }

    public function testWhenDistillRefusesTheHelperStaysOnThePageWithAMessage(): void
    {
        $id = $this->acceptedRequest();
        file_put_contents(self::$fakeDirectory . '/scenario.json', json_encode(['guestSession' => 'reading_limit_reached']));

        $answer = $this->user('rui@example.com')->post("/deliveries/$id/receipt-upload");

        $this->assertSame(200, $answer->status);
        $this->assertStringContainsString("You have used today&apos;s 20 receipt readings. Report the payment instead.", $answer->body);
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM guest_session_requests WHERE request_id = :id', ['id' => $id]));
    }

    public function testExpiredAndCancelledTellTheHelperNothingWasSaved(): void
    {
        $id = $this->acceptedRequest();
        $rui = $this->user('rui@example.com');

        foreach (['expire' => 'Your 10 minutes ran out. Nothing was saved.', 'cancel' => 'You left Distill before sending. Nothing was sent.'] as $action => $message) {
            $fakePage = $this->path((string) $rui->post("/deliveries/$id/receipt-upload")->location());
            $rui->get($this->path((string) $rui->post($fakePage, ['action' => $action])->location()));

            $task = $rui->get("/deliveries/$id")->body;
            $this->assertStringContainsString($message, $task, $action);
            $this->assertStringNotContainsString('Waiting for the receipt from Distill', $task, $action);
        }
    }

    public function testAReturnWithASessionThatIsNotTheHelpersIsIgnored(): void
    {
        $id = $this->acceptedRequest();
        $rui = $this->user('rui@example.com');

        $answer = $rui->get("/deliveries/$id?sessionId=gs_someone_else&result=expired");

        $this->assertSame(303, $answer->status);
        $this->assertSame("/deliveries/$id", $answer->location());
        $this->assertStringNotContainsString('minutes ran out', $rui->get("/deliveries/$id")->body);
    }

    public function testTheRequesterSeesTheWaitingStateAndOnlyTheTwoOfThemCanCheckAgain(): void
    {
        $id = $this->acceptedRequest();
        $rui = $this->user('rui@example.com');
        $rui->post("/deliveries/$id/receipt-upload");                 // the session runs; nothing sent yet

        $joana = $this->user('joana@example.com');
        $page = $joana->get("/requests/$id")->body;
        $this->assertStringContainsString('Waiting for the receipt from Distill', $page);
        $this->assertStringContainsString('Check again', $page);

        // the page load just looked it up: Check again within 30 seconds is not sent to Distill
        $joana->post("/requests/$id/receipt-check");
        $this->assertStringContainsString('Checked a moment ago. Try again in a few seconds.', $joana->get("/requests/$id")->body);

        $callsBefore = $this->callCount();
        $stranger = $this->user('fernanda@example.com');
        $this->assertSame(404, $stranger->post("/requests/$id/receipt-check")->status);
        $this->assertSame(404, $stranger->post("/deliveries/$id/receipt-check")->status);
        $this->assertSame(404, $joana->post("/deliveries/$id/receipt-check")->status, 'the requester is not the helper');
        $this->assertSame($callsBefore, $this->callCount(), 'no call to Distill for them');

        // after 30 seconds the requester's Check again goes to Distill, with the helper as acting user
        $this->fetchValue("UPDATE request_receipt_checks SET last_lookup_at = now() - interval '31 seconds' WHERE request_id = :id RETURNING 1", ['id' => $id]);
        $joana->post("/requests/$id/receipt-check");
        $this->assertStringContainsString('Distill has nothing for this request yet.', $joana->get("/requests/$id")->body);
        $calls = $this->calls();
        $last = end($calls);
        $this->assertSame(['fetchRequestLines', 'rui@example.com', 30], [$last['call'], $last['actingUser'], $last['timeout']]);
    }

    public function testCheckAgainRecoversALostSend(): void
    {
        $id = $this->acceptedRequest();
        $code = trim((string) $this->fetchValue('SELECT request_code FROM requests WHERE id = :id', ['id' => $id]));
        $itemId = (int) $this->fetchValue('SELECT id FROM request_items WHERE request_id = :id', ['id' => $id]);
        $match = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract-examples/request-lines-sent.json'), true)['match'];
        $match['storeNameAsPrinted'] = 'CONTINENTE BOM DIA FOZ';
        $match['purchaseDate'] = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Lisbon')))->format('Y-m-d');
        $match['purchaseTime'] = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Lisbon')))->format('H:i');
        $match['receiptReference'] = 'rcp_http_' . bin2hex(random_bytes(4));
        $match['items'][0]['itemId'] = $itemId;
        $match['items'][0]['lines'][0]['lineId'] = 'ln_http_' . bin2hex(random_bytes(4));
        file_put_contents(self::$fakeDirectory . '/scenario.json', json_encode(['lines' => [$code => 'sent'], 'matches' => [$code => $match]]));

        $rui = $this->user('rui@example.com');
        $rui->get("/deliveries/$id");                                 // the page load finds it

        $this->assertSame('bought', $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $id]));
        $this->assertStringContainsString('receipt checked by Distill', $rui->get("/deliveries/$id")->body);
    }

    public function testTheFakePageNeverExistsInProduction(): void
    {
        $production = TestServer::start(self::PORT_PRODUCTION, [
            'DATABASE_URL' => self::testDatabaseUrl(),
            'APP_ENV' => 'production',
            'DISTILL_CLIENT' => 'fake',
            'DISTILL_FAKE_DIR' => self::$fakeDirectory,
        ]);

        $this->assertSame(404, (new HttpClient($production))->get('/dev/fake-distill/guest/gs_fake_000000000000')->status);
    }

    // --- step 7: the screens after a receipt match ---

    public function testTheRequesterSeesEveryOutcomeAndTheAmountButNeverTheReceiptTotal(): void
    {
        // the fake receipt: item 1 bought in two lines (2 × €1.99), item 2 other brand (€1.49), item 3 not available
        $id = $this->acceptedRequest([['Arroz agulha', null, 'other_brand_ok', 2], ['Ovos', 'Continente', 'other_brand_ok', 1], ['Pão de forma', null, 'other_brand_ok', 1]]);
        $rui = $this->user('rui@example.com');
        $fakePage = $this->path((string) $rui->post("/deliveries/$id/receipt-upload")->location());
        $rui->get($this->path((string) $rui->post($fakePage, ['action' => 'send'])->location()));

        $requester = $this->user('joana@example.com')->get("/requests/$id")->body;
        $this->assertStringContainsString('Checked by receipt', $requester);
        $this->assertStringContainsString('Store on the receipt: CONTINENTE BOM DIA FOZ', $requester); // as printed (contract 0.5)
        $this->assertSame(2, substr_count($requester, 'ARROZ AGULHA'), 'two lines for one item');
        $this->assertStringContainsString('Asked: Ovos (Continente)', $requester);
        $this->assertStringContainsString('Taken: OVOS MARCA CONTINENTE', $requester);
        $this->assertStringContainsString('>Not available</span>', $requester);
        $this->assertStringContainsString('<strong class="receipt-total__amount">€5.47</strong>', $requester);
        $this->assertStringNotContainsString('10.47', $requester, 'the receipt total (with the helper\'s own shopping) is never shown');

        $task = $rui->get("/deliveries/$id")->body;
        $this->assertStringContainsString('Joana will repay €5.47.', $task);
        $this->assertStringNotContainsString('10.47', $task);

        foreach ([[$this->user('joana@example.com'), '/requests', "/requests/$id"], [$rui, '/deliveries', "/deliveries/$id"]] as [$client, $list, $href]) {
            $this->assertStringContainsString('Receipt checked', $this->card($client->get($list)->body, $href), $list);
        }
    }

    public function testAPurchaseReportedByHandLooksAsBeforeWithoutTheBadge(): void
    {
        // demo request 8: delivered, paid with the simulated Continente till (no receipt match)
        $requester = (string) $this->fetchValue('SELECT u.email FROM requests r JOIN users u ON u.id = r.requester_id WHERE r.id = 8');
        $helper = (string) $this->fetchValue('SELECT u.email FROM assignments a JOIN users u ON u.id = a.helper_id WHERE a.request_id = 8');

        $page = $this->user($requester)->get('/requests/8')->body;
        $this->assertStringNotContainsString('Checked by receipt', $page);
        $this->assertStringContainsString('confirmed by Continente (simulation)', $page);
        $this->assertStringNotContainsString('Receipt checked', $this->card($this->user($requester)->get('/requests')->body, '/requests/8'));
        $this->assertStringNotContainsString('Receipt checked', $this->card($this->user($helper)->get('/deliveries')->body, '/deliveries/8'));
        $this->assertStringNotContainsString('Checked by receipt', $this->user($helper)->get('/deliveries/8')->body);
    }

    public function testBeforeSendingTheHelperSeesWhatHappensToThePhoto(): void
    {
        $id = $this->acceptedRequest();

        $this->assertStringContainsString(
            'Scan your receipt in Distill. You have 10 minutes; the photo is deleted afterwards. Only the items for this request are sent.',
            $this->user('rui@example.com')->get("/deliveries/$id")->body
        );
    }

    /** The HTML of one card in a list, found by its link. */
    private function card(string $html, string $href): string
    {
        $this->assertSame(1, preg_match('#<a class="request-card" href="' . preg_quote($href, '#') . '">.*?</a>#s', $html, $match), "card $href");

        return $match[0];
    }

    /**
     * A new accepted request of Joana's at Foz, with Rui as helper; returns its id.
     *
     * @param list<array{0: string, 1: ?string, 2: string, 3: int}> $items product, brand, rule, quantity
     */
    private function acceptedRequest(array $items = [['Arroz agulha', null, 'other_brand_ok', 2]]): int
    {
        $code = 'GF' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $id = (int) $this->fetchValue(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (:joana, 'accepted', true, now() + interval '1 day', :code) RETURNING id",
            ['joana' => self::JOANA, 'code' => $code]
        );
        foreach ($items as $position => [$product, $brand, $rule, $quantity]) {
            $this->fetchValue(
                'INSERT INTO request_items (request_id, position, product, brand, rule, quantity) VALUES (:r, :p, :product, :brand, :rule, :q) RETURNING id',
                ['r' => $id, 'p' => $position + 1, 'product' => $product, 'brand' => $brand, 'rule' => $rule, 'q' => $quantity]
            );
        }
        $this->fetchValue('INSERT INTO request_stores (request_id, store_id) VALUES (:r, :s) RETURNING 1', ['r' => $id, 's' => self::FOZ]);
        $this->fetchValue("INSERT INTO assignments (request_id, helper_id, accepted_at) VALUES (:r, :h, now() - interval '1 hour') RETURNING 1", ['r' => $id, 'h' => self::RUI]);

        return $id;
    }

    private function user(string $email): HttpClient
    {
        return (new HttpClient(self::$url))->logIn($email);
    }

    /** "http://127.0.0.1:8017/deliveries/5?x=1" → "/deliveries/5?x=1" */
    private function path(string $location): string
    {
        $this->assertStringStartsWith(self::$url, $location, 'only ever to our own (fake) address');

        return substr($location, strlen(self::$url));
    }

    /** @return list<array<string, mixed>> */
    private function calls(): array
    {
        $file = self::$fakeDirectory . '/calls.jsonl';

        return is_file($file) ? array_map(fn (string $line): array => json_decode($line, true), file($file, FILE_IGNORE_NEW_LINES)) : [];
    }

    private function callCount(): int
    {
        return count($this->calls());
    }
}
