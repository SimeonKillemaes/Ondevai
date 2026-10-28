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
}
