<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\BringAlongService;

/** Bring along (flow 3): lists to bring along, a request before accepting, and accept. */
final class BringAlongController extends Controller
{
    public function __construct(
        private readonly BringAlongService $bringAlong,
        private readonly StoreRepository $stores,
    ) {
    }

    /** GET /bring-along?store=1&tab=groups|all */
    public function index(): void
    {
        $userId = Auth::requireLogin();

        $feed = $this->bringAlong->feed($userId, $this->storeFromQuery(), Request::query('tab'));
        // step 10, round 2: the new design (body class "ds") is tried on this page first
        $this->render('bring-along/index', ['title' => 'Lists to bring along', 'bodyClass' => 'ds', 'stores' => $this->stores->all()] + $feed);
    }

    /** GET /bring-along/requests/{id}?store=1 */
    public function show(string $id): void
    {
        $userId = Auth::requireLogin();

        $request = $this->bringAlong->requestForHelper($userId, (int) $id, $this->storeFromQuery());
        if ($request === null) {
            // The helper who accepted it continues on the delivery page
            if ($this->bringAlong->delivery($userId, (int) $id) !== null) {
                Response::redirect('/deliveries/' . (int) $id);
            }
            throw new HttpException(404, 'This request does not exist or is no longer open.');
        }

        $this->render('bring-along/show', ['title' => 'Request from ' . $request['requester_first_name'], 'request' => $request]);
    }

    /** POST /bring-along/requests/{id}/accept */
    public function accept(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $outcome = $this->bringAlong->accept($userId, (int) $id);
        if ($outcome === BringAlongService::NOT_FOUND) {
            throw new HttpException(404, 'This request does not exist or is no longer open.');
        }
        if ($outcome === BringAlongService::TAKEN) {
            Session::flash('error', 'Someone else just accepted this request.');
            Response::redirect('/bring-along' . $this->storeSuffix());
        }

        Session::flash('success', 'You accepted the request. Thank you! Below are the address and the request code.');
        Response::redirect('/deliveries/' . (int) $id);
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
