<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\HelpService;

/** Helping a neighbour (flow 3): the feed, a request before accepting, and accept. */
final class HelpController extends Controller
{
    public function __construct(
        private readonly HelpService $help,
        private readonly StoreRepository $stores,
    ) {
    }

    /** GET /help?store=1&tab=groups|all */
    public function index(): void
    {
        $userId = Auth::requireLogin();

        $feed = $this->help->feed($userId, $this->storeFromQuery(), Request::query('tab'));
        $this->render('help/index', ['title' => 'Help a neighbour', 'stores' => $this->stores->all()] + $feed);
    }

    /** GET /help/requests/{id}?store=1 */
    public function show(string $id): void
    {
        $userId = Auth::requireLogin();

        $request = $this->help->requestForHelper($userId, (int) $id, $this->storeFromQuery());
        if ($request === null) {
            // The helper who accepted it continues on the task page
            if ($this->help->task($userId, (int) $id) !== null) {
                Response::redirect('/tasks/' . (int) $id);
            }
            throw new HttpException(404, 'This request does not exist or is no longer open.');
        }

        $this->render('help/show', ['title' => 'Request from ' . $request['requester_first_name'], 'request' => $request]);
    }

    /** POST /help/requests/{id}/accept */
    public function accept(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $outcome = $this->help->accept($userId, (int) $id);
        if ($outcome === HelpService::NOT_FOUND) {
            throw new HttpException(404, 'This request does not exist or is no longer open.');
        }
        if ($outcome === HelpService::TAKEN) {
            Session::flash('error', 'Someone else just accepted this request.');
            Response::redirect('/help' . $this->storeSuffix());
        }

        Session::flash('success', 'You accepted the whole list. Thank you! Below are the address and the request code.');
        Response::redirect('/tasks/' . (int) $id);
    }

    private function storeFromQuery(): ?int
    {
        $store = Request::query('store') !== '' ? Request::query('store') : Request::post('store');

        return ctype_digit($store) ? (int) $store : null;
    }

    private function storeSuffix(): string
    {
        $store = $this->storeFromQuery();

        return $store === null ? '' : '?store=' . $store;
    }
}
