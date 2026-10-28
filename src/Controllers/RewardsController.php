<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\UserRepository;

/** Rewards page (US-20): the user's own points only. */
final class RewardsController extends Controller
{
    public function __construct(
        private readonly PointsRepository $points,
        private readonly UserRepository $users,
    ) {
    }

    /** GET /rewards */
    public function index(): void
    {
        $userId = Auth::requireLogin();
        $user = $this->users->findById($userId);

        $this->render('rewards/index', [
            'title' => 'Rewards',
            'balance' => $this->points->balanceOf($userId),
            'history' => $this->points->historyOf($userId),
            'hasCard' => $user['card_number'] !== null,
        ]);
    }
}
