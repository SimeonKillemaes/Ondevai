<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Services\BringAlongService;
use OndeVai\Services\ClosingService;
use OndeVai\Services\GuestSessionService;
use OndeVai\Services\PointsService;
use OndeVai\Services\ReceiptLookupService;
use OndeVai\Services\RequestStatus;

/** My deliveries: the requests a helper accepted. Only the accepted helper can open one. */
final class DeliveryController extends Controller
{
    private const PAYMENT_MESSAGES = [
        BringAlongService::PAYMENT_CONFIRMED => ['success', 'Continente confirmed your payment (simulation). Thank you!'],
        BringAlongService::PAYMENT_NOT_CONFIRMED => ['notice', 'Continente could not confirm this purchase, so it is saved as not verified – no points for this delivery.'],
        BringAlongService::PAYMENT_UNVERIFIED => ['notice', 'Payment saved as not verified – no points for this delivery.'],
    ];

    public function __construct(
        private readonly BringAlongService $bringAlong,
        private readonly ClosingService $closing,
        private readonly ReceiptLookupService $receipts,
        private readonly ?GuestSessionService $guestSessions,   // null while Distill is not configured
    ) {
    }

    /** GET /deliveries */
    public function index(): void
    {
        $userId = Auth::requireLogin();

        $this->render('deliveries/index', ['title' => 'My deliveries'] + $this->bringAlong->deliveries($userId));
    }

    /**
     * GET /deliveries/{id}. Also the return page after Distill (?sessionId=…&result=…, US-34): the
     * parameters only choose a message, then the browser goes to the clean address.
     */
    public function show(string $id): void
    {
        $userId = Auth::requireLogin();
        $delivery = $this->findDelivery($userId, (int) $id);

        if (isset($_GET['sessionId']) || isset($_GET['result'])) {
            $message = $this->guestSessions?->handleReturn(
                $userId,
                (int) $id,
                $delivery['status'],
                self::firstName($delivery),
                Request::query('sessionId'),
                Request::query('result'),
            );
            if ($message !== null) {
                Session::flash($message[0], $message[1]);
            }
            Response::redirect('/deliveries/' . (int) $id);
        }

        // An accepted request: ask Distill whether a receipt got lost (at most every 30 s, never blocks the page)
        if ($delivery['status'] === RequestStatus::ACCEPTED) {
            $this->receipts->lookupQuietly((int) $id, ReceiptLookupService::PAGE_LOAD_TIMEOUT);
        }

        $this->renderDelivery($userId, (int) $id, []);
    }

    /** POST /deliveries/{id}/receipt-upload – start a Distill guest session and go there (US-34) */
    public function receiptUpload(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $delivery = $this->findDelivery($userId, (int) $id);

        if ($this->guestSessions === null) {
            Session::flash('error', 'Receipt upload is not available. Report the payment instead.');
            Response::redirect('/deliveries/' . (int) $id);
        }
        if ($delivery['status'] !== RequestStatus::ACCEPTED) {
            Session::flash('notice', 'This request is no longer waiting for a receipt.');
            Response::redirect('/deliveries/' . (int) $id);
        }

        $result = $this->guestSessions->start($userId, (int) $id);
        if ($result['url'] !== null) {
            Response::redirect($result['url']);
        }

        $this->renderDelivery($userId, (int) $id, [], 200, [], $result['error']);
    }

    /** POST /deliveries/{id}/receipt-check – "Check again" by the helper (US-35) */
    public function receiptCheck(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $delivery = $this->findDelivery($userId, (int) $id);   // only the accepted helper; anyone else: 404, no call

        $result = $this->receipts->lookupQuietly((int) $id, ReceiptLookupService::CHECK_AGAIN_TIMEOUT);
        [$type, $message] = ReceiptLookupService::message($result, true, self::firstName($delivery));
        Session::flash($type, $message);
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** POST /deliveries/{id}/checklist */
    public function checklist(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $delivery = $this->findDelivery($userId, (int) $id);

        // One radio group per item, named outcome[0], outcome[1]…; a group with nothing chosen is missing
        $chosen = Request::postMap('outcome');
        $submitted = [];
        foreach (array_keys($delivery['items']) as $index) {
            $submitted[] = $chosen[$index] ?? '';
        }

        $errors = $this->bringAlong->saveChecklist($userId, (int) $id, $submitted);
        if ($errors !== []) {
            $this->renderDelivery($userId, (int) $id, $errors, 422);
            return;
        }

        Session::flash('success', 'Checklist saved.');
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** POST /deliveries/{id}/payment – after paying at the till (US-12, US-13) */
    public function payment(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $this->findDelivery($userId, (int) $id);

        $input = Request::only(['store', 'amount', 'card_scanned']);
        $result = $this->bringAlong->reportPayment($userId, (int) $id, $input);
        if ($result['errors'] !== []) {
            $this->renderDelivery($userId, (int) $id, $result['errors'], 422, $input);
            return;
        }

        [$type, $message] = self::PAYMENT_MESSAGES[$result['outcome']];
        Session::flash($type, $message);
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** POST /deliveries/{id}/delivered */
    public function delivered(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $this->findDelivery($userId, (int) $id);

        if ($this->bringAlong->markDelivered($userId, (int) $id)) {
            Session::flash('success', 'Marked as delivered. Thank you for helping!');
        } else {
            Session::flash('error', 'This request can only be marked delivered after the payment is reported.');
        }
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** POST /deliveries/{id}/nothing-available – every item skipped: close without payment (US-10) */
    public function nothingAvailable(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $delivery = $this->findDelivery($userId, (int) $id);

        $reason = $this->bringAlong->closeNothingAvailable($userId, (int) $id);
        if ($reason === null) {
            $firstName = explode(' ', $delivery['requester_name'])[0];
            Session::flash('success', 'Request closed: nothing was available. ' . $firstName . ' sees a message.');
        } else {
            Session::flash('error', $reason);
        }
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** POST /deliveries/{id}/payment-received – closes the request and decides the points (US-16, US-17) */
    public function paymentReceived(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $delivery = $this->findDelivery($userId, (int) $id);

        $result = $this->closing->confirmPaymentReceived($userId, (int) $id);
        if ($result['error'] !== null) {
            Session::flash('error', $result['error']);
        } else {
            $firstName = explode(' ', $delivery['requester_name'])[0];
            $type = $result['pointsResult'] === PointsService::CREDITED ? 'success' : 'notice';
            Session::flash($type, 'Request closed. ' . PointsService::message($result['pointsResult'], $firstName) . '.');
        }
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** POST /deliveries/{id}/rating – rate the requester (US-25) */
    public function rate(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $this->findDelivery($userId, (int) $id);

        $input = Request::only(['stars', 'comment']);
        $errors = $this->closing->rate($userId, (int) $id, $input);
        if ($errors !== []) {
            $this->renderDelivery($userId, (int) $id, $errors, 422, $input);
            return;
        }

        Session::flash('success', 'Thank you for your rating.');
        Response::redirect('/deliveries/' . (int) $id);
    }

    /** @param array<string, mixed> $delivery */
    private static function firstName(array $delivery): string
    {
        return explode(' ', (string) $delivery['requester_name'])[0];
    }

    /** @return array<string, mixed> */
    private function findDelivery(int $userId, int $requestId): array
    {
        $delivery = $this->bringAlong->delivery($userId, $requestId);
        if ($delivery === null) {
            throw new HttpException(404, 'This delivery does not exist.');
        }

        return $delivery;
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function renderDelivery(int $userId, int $requestId, array $errors, int $status = 200, array $old = [], ?string $receiptError = null): void
    {
        $delivery = $this->findDelivery($userId, $requestId);

        $this->render('deliveries/show', [
            'title' => 'Delivery ' . $delivery['request_code'],
            'delivery' => $delivery,
            'ratings' => $this->closing->ratingsFor($requestId),
            'errors' => $errors,
            'old' => $old,
            'receipt' => $this->receipts->panel($requestId, $delivery['status'], self::firstName($delivery)),
            'receiptError' => $receiptError,
            'overview' => $this->receipts->overview($requestId),   // null without a receipt match
        ], $status);
    }
}
