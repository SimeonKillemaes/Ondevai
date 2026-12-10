<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\ClosingService;
use OndeVai\Services\ReceiptLookupService;
use OndeVai\Services\RequestService;
use OndeVai\Services\RequestStatus;
use OndeVai\Services\RequestValidator;

/**
 * The requester's side of requests (flow 2). Every action needs a logged-in user,
 * and a user only ever sees or changes their own requests.
 */
final class RequestController extends Controller
{
    private const ITEM_FIELDS = ['product', 'brand', 'quantity', 'rule'];
    private const EMPTY_ITEM = ['product' => '', 'brand' => '', 'quantity' => '1', 'rule' => RequestValidator::RULE_OTHER_BRAND_OK];

    public function __construct(
        private readonly RequestService $requests,
        private readonly UserRepository $users,
        private readonly StoreRepository $stores,
        private readonly GroupRepository $groups,
        private readonly ClosingService $closing,
        private readonly ReceiptLookupService $receipts,
    ) {
    }

    /** GET /requests – My requests */
    public function index(): void
    {
        $userId = Auth::requireLogin();

        $lists = $this->requests->listForRequester($userId);
        $this->render('requests/index', ['title' => 'My requests'] + $lists);
    }

    /** GET /requests/new */
    public function create(): void
    {
        $userId = Auth::requireLogin();
        $user = $this->users->findById($userId);

        $this->renderForm($userId, null, [
            'items' => [self::EMPTY_ITEM],
            'stores' => [(string) $user['home_store_id']], // the usual Continente is checked by default
            'deadline_date' => '',
            'deadline_time' => '',
            'estimated_total' => '',
            'everyone' => true,
            'groups' => [],
        ], []);
    }

    /** POST /requests */
    public function store(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $input = $this->formInput();
        $result = $this->requests->create($userId, $input);
        if ($result['errors'] !== []) {
            $this->renderForm($userId, null, $input, $result['errors'], 422);
            return;
        }

        Session::flash('success', 'Your request has been posted. Neighbours can now see it.');
        Response::redirect('/requests/' . $result['requestId']);
    }

    /** GET /requests/{id} */
    public function show(string $id): void
    {
        $userId = Auth::requireLogin();
        $request = $this->findOwnRequest($userId, (int) $id);

        // Accepted: ask Distill whether a receipt got lost (at most every 30 s, never blocks the page; US-35)
        if ($request['status'] === RequestStatus::ACCEPTED) {
            $this->receipts->lookupQuietly((int) $request['id'], ReceiptLookupService::PAGE_LOAD_TIMEOUT);
        }

        $this->renderShow($userId, (int) $id, []);
    }

    /** POST /requests/{id}/receipt-check – "Check again" by the requester (US-35); X-Acting-User stays the helper */
    public function receiptCheck(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $request = $this->findOwnRequest($userId, (int) $id);   // only the requester; anyone else: 404, no call

        $result = $this->receipts->lookupQuietly((int) $request['id'], ReceiptLookupService::CHECK_AGAIN_TIMEOUT);
        [$type, $message] = ReceiptLookupService::message($result, false, '');
        Session::flash($type, $message);
        Response::redirect('/requests/' . $request['id']);
    }

    /** POST /requests/{id}/paid – "I have paid and received my groceries" (US-16) */
    public function confirmPaid(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $request = $this->findOwnRequest($userId, (int) $id);

        $reason = $this->closing->confirmPaidByRequester($userId, (int) $request['id']);
        if ($reason === null) {
            Session::flash('success', 'Thank you! Your helper now confirms that they received the payment.');
        } else {
            Session::flash('error', $reason);
        }
        Response::redirect('/requests/' . $request['id']);
    }

    /** POST /requests/{id}/rating – rate the helper (US-25) */
    public function rate(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $request = $this->findOwnRequest($userId, (int) $id);

        $input = Request::only(['stars', 'comment']);
        $errors = $this->closing->rate($userId, (int) $request['id'], $input);
        if ($errors !== []) {
            $this->renderShow($userId, (int) $request['id'], $errors, 422, $input);
            return;
        }

        Session::flash('success', 'Thank you for your rating.');
        Response::redirect('/requests/' . $request['id']);
    }

    /**
     * @param array<string, string> $errors rating errors
     * @param array<string, string> $old the rating form values after an error
     */
    private function renderShow(int $userId, int $requestId, array $errors, int $status = 200, array $old = []): void
    {
        $request = $this->findOwnRequest($userId, $requestId);

        $this->render('requests/show', [
            'title' => 'Request ' . $request['request_code'],
            'request' => $request,
            'timeline' => RequestStatus::timeline($request['status']),
            'ratings' => $this->closing->ratingsFor($requestId),
            'errors' => $errors,
            'old' => $old,
            'receipt' => $this->receipts->panel($requestId, $request['status'], ''),
            'overview' => $this->receipts->overview($requestId),   // null without a receipt match
        ], $status);
    }

    /** GET /requests/{id}/edit – the form filled in with the current request (US-28) */
    public function edit(string $id): void
    {
        $userId = Auth::requireLogin();
        $request = $this->findOwnRequest($userId, (int) $id);
        $this->requireOpen($request, 'This request can no longer be changed.');

        $items = array_map(fn (array $item): array => [
            'product' => $item['product'],
            'brand' => $item['brand'] ?? '',
            'quantity' => (string) $item['quantity'],
            'rule' => $item['rule'],
        ], $request['items']);

        $this->renderForm($userId, $request, [
            'items' => $items,
            'stores' => array_map('strval', $request['store_ids']),
            'deadline_date' => local_time($request['deadline'], RequestValidator::DATE_FORMAT),
            'deadline_time' => local_time($request['deadline'], RequestValidator::TIME_FORMAT),
            'estimated_total' => $request['estimated_total'] === null ? '' : str_replace('.', ',', $request['estimated_total']),
            'everyone' => $request['visible_to_all'],
            'groups' => array_map('strval', $request['group_ids']),
        ], []);
    }

    /** POST /requests/{id}/edit */
    public function update(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $request = $this->findOwnRequest($userId, (int) $id);

        $input = $this->formInput();
        $result = $this->requests->update($userId, (int) $request['id'], $input);

        switch ($result['outcome']) {
            case RequestService::UPDATE_INVALID:
                $this->renderForm($userId, $request, $input, $result['errors'], 422);
                return;
            case RequestService::UPDATE_NOT_FOUND:
                throw new HttpException(404, 'This request does not exist.');
            case RequestService::UPDATE_NOT_OPEN:
                // e.g. a helper accepted it while the requester was editing
                Session::flash('error', 'Your changes were not saved: this request has already been accepted, has expired or was cancelled.');
                break;
            default:
                Session::flash('success', 'Your changes have been saved.');
        }
        Response::redirect('/requests/' . $request['id']);
    }

    /** GET /requests/{id}/cancel – asks for confirmation */
    public function confirmCancel(string $id): void
    {
        $userId = Auth::requireLogin();
        $request = $this->findOwnRequest($userId, (int) $id);
        $this->requireOpen($request, 'This request can no longer be cancelled.');

        $this->render('requests/cancel', ['title' => 'Cancel request', 'request' => $request]);
    }

    /** POST /requests/{id}/cancel */
    public function cancel(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $request = $this->findOwnRequest($userId, (int) $id);

        if ($this->requests->cancel($userId, (int) $request['id'])) {
            Session::flash('success', 'Your request has been cancelled.');
        } else {
            Session::flash('error', 'This request can no longer be cancelled.');
        }
        Response::redirect('/requests/' . $request['id']);
    }

    /** The submitted request form (new and edit use the same fields). */
    private function formInput(): array
    {
        return [
            'items' => Request::postRows('items', self::ITEM_FIELDS),
            'stores' => Request::postList('stores'),
            'deadline_date' => Request::post('deadline_date'),
            'deadline_time' => Request::post('deadline_time'),
            'estimated_total' => Request::post('estimated_total'),
            'everyone' => Request::post('everyone') === '1',
            'groups' => Request::postList('groups'),
        ];
    }

    /**
     * Someone else's request answers "not found" (404), so nobody can find out which ids exist.
     *
     * @return array<string, mixed>
     */
    private function findOwnRequest(int $userId, int $requestId): array
    {
        $request = $this->requests->findForRequester($userId, $requestId);
        if ($request === null) {
            throw new HttpException(404, 'This request does not exist.');
        }

        return $request;
    }

    /** Editing and cancelling are only possible while the request is open. */
    private function requireOpen(array $request, string $message): void
    {
        if ($request['status'] !== RequestStatus::OPEN) {
            Session::flash('error', $message);
            Response::redirect('/requests/' . $request['id']);
        }
    }

    /**
     * @param array<string, mixed>|null $request the request being edited, or null for a new one
     * @param array<string, mixed> $input the values to show in the form
     * @param array<string, string> $errors
     */
    private function renderForm(int $userId, ?array $request, array $input, array $errors, int $status = 200): void
    {
        if ($input['items'] === []) {
            $input['items'] = [self::EMPTY_ITEM];
        }

        $this->render('requests/form', [
            'title' => $request === null ? 'New request' : 'Edit request',
            'request' => $request,
            'input' => $input,
            'errors' => $errors,
            'stores' => $this->stores->all(),
            'groups' => $this->groups->groupsOfMember($userId),
        ], $status);
    }
}
