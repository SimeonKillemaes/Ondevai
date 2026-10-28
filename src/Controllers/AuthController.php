<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\AccountService;

/** Register, log in and log out (US-01). */
final class AuthController extends Controller
{
    private const REGISTER_FIELDS = ['name', 'email', 'address', 'postcode', 'home_store_id'];

    public function __construct(
        private readonly AccountService $accounts,
        private readonly StoreRepository $stores,
    ) {
    }

    /** GET /register */
    public function showRegister(): void
    {
        Auth::requireGuest();

        $this->renderRegister([], []);
    }

    /** POST /register */
    public function register(): void
    {
        Auth::requireGuest();
        $this->verifyCsrf();

        $input = Request::only(self::REGISTER_FIELDS);
        $input['password'] = Request::post('password', trim: false);

        $result = $this->accounts->register($input);
        if (!$result->ok()) {
            unset($input['password']); // never send the password back to the browser
            $this->renderRegister($input, $result->errors, 422);
            return;
        }

        Auth::login($result->userId, $input['name']);
        Session::flash('success', 'Welcome to OndeVai! Your account has been created.');
        if ($result->notice !== null) {
            Session::flash('notice', $result->notice);
        }
        Response::redirect(Auth::takeReturnPath() ?? '/dashboard');
    }

    /** GET /login */
    public function showLogin(): void
    {
        Auth::requireGuest();

        $this->render('auth/login', ['title' => 'Log in', 'email' => '', 'error' => null]);
    }

    /** POST /login */
    public function login(): void
    {
        Auth::requireGuest();
        $this->verifyCsrf();

        $email = Request::post('email');
        $user = $this->accounts->authenticate($email, Request::post('password', trim: false));

        if ($user === null) {
            // One message for both cases, so nobody can find out which emails have an account
            $this->render('auth/login', [
                'title' => 'Log in',
                'email' => $email,
                'error' => 'Wrong email or password.',
            ], 422);
            return;
        }

        Auth::login($user['id'], $user['name']);
        // back to the invite link when that is where the user came from (US-19)
        Response::redirect(Auth::takeReturnPath() ?? '/dashboard');
    }

    /** POST /logout */
    public function logout(): void
    {
        $this->verifyCsrf();

        Auth::logout();
        Response::redirect('/');
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function renderRegister(array $old, array $errors, int $status = 200): void
    {
        $this->render('auth/register', [
            'title' => 'Register',
            'stores' => $this->stores->all(),
            'old' => $old,
            'errors' => $errors,
        ], $status);
    }
}
