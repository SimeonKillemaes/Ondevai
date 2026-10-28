<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;

/** The start page after logging in: points, rating and the main actions. */
final class DashboardController extends Controller
{
    public function __construct(
        private readonly PointsRepository $points,
        private readonly RatingRepository $ratings,
    ) {
    }

    /** GET /dashboard */
    public function show(): void
    {
        $userId = Auth::requireLogin();

        $this->render('dashboard', [
            'title' => 'Dashboard',
            'firstName' => explode(' ', Auth::userName())[0],
            'balance' => $this->points->balanceOf($userId),
            'rating' => $this->ratings->averageOf($userId),
        ]);
    }
}
