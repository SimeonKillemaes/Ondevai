<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\ConnectionService;
use OndeVai\Services\ConnectRules;

/**
 * The connect page /connect/distill?state=…&returnUrl=… (US-29, contract section 2).
 * Distill opens it; the user confirms or cancels; OndeVai sends them back to Distill.
 * The parameters are checked first, so OndeVai never redirects to an address that is not Distill's.
 */
final class ConnectController extends Controller
{
    public function __construct(
        private readonly ConnectionService $connections,
        private readonly UserRepository $users,
        private readonly string $distillOrigin,
    ) {
    }

    /** GET /connect/distill */
    public function show(): void
    {
        $state = self::rawQuery('state');
        $returnUrl = self::rawQuery('returnUrl');
        $this->requireValidParameters($state, $returnUrl);

        if (!Auth::check()) {
            // after logging in (or registering) the user comes back here, with the same parameters
            Auth::rememberReturnPath('/connect/distill?' . http_build_query(
                ['state' => $state, 'returnUrl' => $returnUrl], '', '&', PHP_QUERY_RFC3986
            ));
        }
        $userId = Auth::requireLogin();
        $user = $this->users->findById($userId);

        $this->render('connect/distill', [
            'title' => 'Connect Distill',
            'email' => (string) ($user['email'] ?? ''),
            'state' => $state,
            'returnUrl' => $returnUrl,
        ]);
    }

    /** POST /connect/distill – Confirm or Cancel */
    public function decide(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $state = Request::post('state', trim: false);
        $returnUrl = Request::post('returnUrl', trim: false);
        $this->requireValidParameters($state, $returnUrl); // checked again: form fields can be changed

        $parameters = match (Request::post('decision')) {
            'confirm' => ['code' => $this->connections->createCode($userId, $state, $returnUrl), 'state' => $state],
            'cancel' => ['error' => 'cancelled', 'state' => $state],
            default => throw new HttpException(400, 'Please choose Confirm or Cancel.'),
        };

        Response::redirect(ConnectRules::redirectUrl($returnUrl, $parameters));
    }

    private function requireValidParameters(string $state, string $returnUrl): void
    {
        if (!ConnectRules::isValid($state, $returnUrl, $this->distillOrigin)) {
            throw new HttpException(400, ConnectRules::INVALID_LINK);
        }
    }

    /** A query value exactly as sent (not trimmed), because state must go back unchanged. */
    private static function rawQuery(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
