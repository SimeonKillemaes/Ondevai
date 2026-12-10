<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\AccountService;
use OndeVai\Services\ConnectionService;

/** Profile details (US-01) and Cartão Continente (US-11). Users can only change their own profile. */
final class ProfileController extends Controller
{
    private const DETAIL_FIELDS = ['name', 'address', 'postcode', 'home_store_id'];

    public function __construct(
        private readonly AccountService $accounts,
        private readonly UserRepository $users,
        private readonly StoreRepository $stores,
        private readonly RatingRepository $ratings,
        private readonly PointsRepository $points,
        private readonly ConnectionService $connections,
    ) {
    }

    /** GET /profile */
    public function show(): void
    {
        $userId = Auth::requireLogin();

        $this->renderProfile($userId);
    }

    /** POST /profile */
    public function update(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $input = Request::only(self::DETAIL_FIELDS);
        $result = $this->accounts->updateProfile($userId, $input);

        if (!$result->ok()) {
            $this->renderProfile($userId, old: $input, errors: $result->errors, status: 422);
            return;
        }

        Auth::rename($input['name']);
        Session::flash('success', 'Your profile has been saved.');
        if ($result->notice !== null) {
            Session::flash('notice', $result->notice);
        }
        Response::redirect('/profile');
    }

    /** POST /profile/card */
    public function linkCard(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $cardInput = Request::only(['card_number', 'phone']);
        $result = $this->accounts->linkCard($userId, $cardInput['card_number'], $cardInput['phone']);

        if (!$result->ok()) {
            $this->renderProfile($userId, cardOld: $cardInput, cardErrors: $result->errors, status: 422);
            return;
        }

        Session::flash('success', 'Your Cartão Continente is linked.');
        Response::redirect('/profile');
    }

    /** POST /profile/card/remove */
    public function removeCard(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $this->accounts->removeCard($userId);
        Session::flash('success', 'Your Cartão Continente has been removed.');
        Response::redirect('/profile');
    }

    /** GET /profile/distill/disconnect – asks for confirmation first (US-30) */
    public function confirmDisconnectDistill(): void
    {
        $userId = Auth::requireLogin();

        if ($this->connections->connectionFor($userId) === null) {
            Session::flash('notice', 'Your account is not connected to Distill.');
            Response::redirect('/profile');
        }

        $this->render('profile/distill-disconnect', ['title' => 'Disconnect Distill']);
    }

    /** POST /profile/distill/disconnect */
    public function disconnectDistill(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        if ($this->connections->disconnectUser($userId)) {
            Session::flash('success', 'Distill is disconnected. It can no longer see your requests or send receipt lines.');
        } else {
            Session::flash('notice', 'Your account is not connected to Distill.');
        }
        Response::redirect('/profile');
    }

    /**
     * @param array<string, string>|null $old values to show instead of the saved ones (after an error)
     * @param array<string, string> $errors
     * @param array<string, string> $cardOld
     * @param array<string, string> $cardErrors
     */
    private function renderProfile(
        int $userId,
        ?array $old = null,
        array $errors = [],
        array $cardOld = [],
        array $cardErrors = [],
        int $status = 200,
    ): void {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw new HttpException(404, 'Your account could not be found.');
        }

        $this->render('profile', [
            'title' => 'Profile',
            'user' => $user,
            'rating' => $this->ratings->averageOf($userId),
            'balance' => $this->points->balanceOf($userId),
            'stores' => $this->stores->all(),
            'old' => $old ?? [
                'name' => $user['name'],
                'address' => $user['address'],
                'postcode' => $user['postcode'],
                'home_store_id' => (string) $user['home_store_id'],
            ],
            'errors' => $errors,
            'cardOld' => $cardOld,
            'cardErrors' => $cardErrors,
            'distill' => $this->connections->connectionFor($userId),
        ], $status);
    }
}
