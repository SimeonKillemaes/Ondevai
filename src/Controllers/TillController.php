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
use OndeVai\Services\TillService;

/** "Continente till – simulation" (US-12). */
final class TillController extends Controller
{
    private const FIELDS = ['store', 'code', 'card_number', 'amount'];

    public function __construct(
        private readonly TillService $till,
        private readonly HelpService $help,
        private readonly StoreRepository $stores,
    ) {
    }

    /** GET /till?code=…&store=… (the task page fills in code and store; never the card) */
    public function show(): void
    {
        Auth::requireLogin();

        $this->renderTill(['store' => Request::query('store'), 'code' => Request::query('code'), 'card_number' => '', 'amount' => ''], []);
    }

    /** POST /till */
    public function pay(): void
    {
        Auth::requireLogin();
        $this->verifyCsrf();

        $input = Request::only(self::FIELDS);
        $result = $this->till->pay($input);
        if ($result['errors'] !== []) {
            $this->renderTill($input, $result['errors'], 422);
            return;
        }

        Session::flash('success', 'Payment registered by the Continente till.');
        Response::redirect('/till/receipts/' . $result['transactionId']);
    }

    /** GET /till/receipts/{id} – only for the helper of that request */
    public function receipt(string $id): void
    {
        $userId = Auth::requireLogin();

        $receipt = $this->till->receipt((int) $id);
        if ($receipt === null || $this->help->task($userId, (int) $receipt['request_id']) === null) {
            throw new HttpException(404, 'This receipt does not exist.');
        }

        $this->render('till/receipt', ['title' => 'Till receipt', 'receipt' => $receipt]);
    }

    /**
     * @param array<string, string> $input
     * @param array<string, string> $errors
     */
    private function renderTill(array $input, array $errors, int $status = 200): void
    {
        $this->render('till/index', [
            'title' => 'Continente till – simulation',
            'input' => $input,
            'errors' => $errors,
            'stores' => $this->stores->all(),
        ], $status);
    }
}
