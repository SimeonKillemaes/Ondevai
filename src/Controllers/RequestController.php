<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\Clock;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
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

    public function __construct(
        private readonly RequestService $requests,
        private readonly UserRepository $users,
        private readonly StoreRepository $stores,
        private readonly GroupRepository $groups,
        private readonly Clock $clock,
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

        $this->renderForm($userId, [
            'items' => [['product' => '', 'brand' => '', 'quantity' => '1', 'rule' => RequestValidator::RULE_OTHER_BRAND_OK]],
            'stores' => [(string) $user['home_store_id']], // the usual Continente is checked by default
            'deadline' => '',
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

        $input = [
            'items' => Request::postRows('items', self::ITEM_FIELDS),
            'stores' => Request::postList('stores'),
            'deadline' => Request::post('deadline'),
            'estimated_total' => Request::post('estimated_total'),
            'everyone' => Request::post('everyone') === '1',
            'groups' => Request::postList('groups'),
        ];

        $result = $this->requests->create($userId, $input);
        if ($result['errors'] !== []) {
            $this->renderForm($userId, $input, $result['errors'], 422);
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

        $this->render('requests/show', [
            'title' => 'Request ' . $request['request_code'],
            'request' => $request,
            'timeline' => RequestStatus::timeline($request['status']),
        ]);
    }

    /** GET /requests/{id}/cancel – asks for confirmation */
    public function confirmCancel(string $id): void
    {
        $userId = Auth::requireLogin();
        $request = $this->findOwnRequest($userId, (int) $id);

        if ($request['status'] !== RequestStatus::OPEN) {
            Session::flash('error', 'This request can no longer be cancelled.');
            Response::redirect('/requests/' . $request['id']);
        }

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

    /**
     * @param array<string, mixed> $input the values to show in the form
     * @param array<string, string> $errors
     */
    private function renderForm(int $userId, array $input, array $errors, int $status = 200): void
    {
        $now = $this->clock->now();
        if ($input['items'] === []) {
            $input['items'] = [['product' => '', 'brand' => '', 'quantity' => '1', 'rule' => RequestValidator::RULE_OTHER_BRAND_OK]];
        }

        $this->render('requests/new', [
            'title' => 'New request',
            'input' => $input,
            'errors' => $errors,
            'stores' => $this->stores->all(),
            'groups' => $this->groups->groupsOfMember($userId),
            // limits for the date picker; the server checks them again
            'deadlineMin' => $now->format(RequestValidator::DEADLINE_FORMAT),
            'deadlineMax' => $now->modify('+' . RequestValidator::MAX_DAYS_AHEAD . ' days')->format(RequestValidator::DEADLINE_FORMAT),
        ], $status);
    }
}
