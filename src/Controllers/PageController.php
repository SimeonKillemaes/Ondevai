<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\Response;

final class PageController extends Controller
{
    /** GET / – for visitors; logged-in users go straight to their dashboard. */
    public function landing(): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }

        $this->render('landing', ['title' => 'Welcome']);
    }

    /** GET /dashboard – placeholder until the request flows are built. */
    public function dashboard(): void
    {
        Auth::requireLogin();

        $firstName = explode(' ', Auth::userName())[0];
        $this->render('dashboard', ['title' => 'Dashboard', 'firstName' => $firstName]);
    }
}
