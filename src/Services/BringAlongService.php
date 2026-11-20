<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Clock;
use OndeVai\Core\Transaction;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use OndeVai\Repositories\UserRepository;
use PDO;
use PDOException;

/**
 * "Bring along": the helper's side (flow 3). Lists to bring along, accept, My deliveries,
 * checklist, reporting the payment (confirmed by Continente when possible) and delivered.
 * Status changes go through RequestRepository as atomic "WHERE status = …" updates.
 */
final class BringAlongService
{
    private const UNIQUE_VIOLATION = '23505';

    // Outcomes of accept()
    public const ACCEPTED = 'accepted';
    public const TAKEN = 'taken';        // someone else was first (or it is no longer open)
    public const NOT_FOUND = 'not_found';

    // Outcomes of reportPayment()
    public const PAYMENT_CONFIRMED = 'confirmed';         // Continente confirmed it: verified
    public const PAYMENT_NOT_CONFIRMED = 'not_confirmed'; // asked Continente, but it did not confirm
    public const PAYMENT_UNVERIFIED = 'unverified';       // no card, or the card was not scanned

    public function __construct(
        private readonly PDO $db,
        private readonly RequestRepository $requests,
        private readonly AssignmentRepository $assignments,
        private readonly TillTransactionRepository $tillTransactions,
        private readonly StoreRepository $stores,
        private readonly GroupRepository $groups,
        private readonly UserRepository $users,
        private readonly ContinenteGateway $continente,
        private readonly Clock $clock,
        private readonly PaymentReportValidator $paymentRules = new PaymentReportValidator(),
    ) {
    }

    /**
     * The feed for one store and tab, nearest first. When no (valid) store is given,
     * the helper's usual Continente is used.
     *
     * @return array{store: array<string, mixed>, tab: string, requests: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function feed(int $helperId, ?int $storeId, string $tab): array
    {
        $this->expireOverdue();
        $store = $this->chosenStore($helperId, $storeId);
        $tab = $tab === FeedRules::TAB_ALL ? FeedRules::TAB_ALL : FeedRules::TAB_GROUPS;
        $myGroups = $this->groupIdsOf($helperId);
        $now = $this->clock->now();

        $visible = array_values(array_filter(
            $this->requests->openForFeed($helperId, (int) $store['id'], $now),
            fn (array $request): bool => FeedRules::canSee($request, $helperId, $myGroups, $now)
        ));

        $counts = [];
        foreach ([FeedRules::TAB_GROUPS, FeedRules::TAB_ALL] as $each) {
            $counts[$each] = count(array_filter($visible, fn (array $r): bool => FeedRules::isInTab($r, $each, $myGroups)));
        }

        $inTab = array_values(array_filter($visible, fn (array $r): bool => FeedRules::isInTab($r, $tab, $myGroups)));

        // Which of my groups each request is shared with, shown on the cards in "My groups"
        $myGroupNames = array_column($this->groups->groupsOfMember($helperId), 'name', 'id');
        foreach ($inTab as &$request) {
            $request['group_names'] = FeedRules::sharedGroupNames($request, $myGroupNames);
        }
        unset($request);

        return [
            'store' => $store,
            'tab' => $tab,
            'requests' => FeedRules::sortByDistance($inTab, self::coordinatesOf($store)),
            'counts' => $counts,
        ];
    }

    /**
     * A request as a helper sees it before accepting (no address). Null when this helper
     * may not see it: also for group-only requests via a direct URL.
     *
     * @return array<string, mixed>|null
     */
    public function requestForHelper(int $helperId, int $requestId, ?int $storeId): ?array
    {
        $this->expireOverdue();
        $request = $this->requests->findForHelper($requestId);
        if ($request === null || !FeedRules::canSee($request, $helperId, $this->groupIdsOf($helperId), $this->clock->now())) {
            return null;
        }

        $store = $this->chosenStore($helperId, $storeId);
        $request['items'] = $this->requests->itemsOf($requestId);
        $request['distance_km'] = Distance::km(self::coordinatesOf($store), FeedRules::homeOf($request));
        $request['from_store'] = $store;

        return $request;
    }

    /** US-09: one of ACCEPTED, TAKEN or NOT_FOUND. */
    public function accept(int $helperId, int $requestId): string
    {
        $this->expireOverdue();
        $request = $this->requests->findForHelper($requestId);

        // Your own request, or one not shared with you: as if it does not exist
        if ($request === null
            || (int) $request['requester_id'] === $helperId
            || !FeedRules::isSharedWith($request, $this->groupIdsOf($helperId))) {
            return self::NOT_FOUND;
        }
        if ($request['status'] !== RequestStatus::OPEN) {
            return in_array($request['status'], [RequestStatus::EXPIRED, RequestStatus::CANCELLED], true)
                ? self::NOT_FOUND
                : self::TAKEN;
        }

        // The repository checks everything again inside one atomic UPDATE: that decides a race
        try {
            $accepted = $this->requests->accept($requestId, $helperId, $this->clock->now());
        } catch (PDOException $exception) {
            // The unique request_id on assignments: someone else's assignment got there first
            if ($exception->getCode() === self::UNIQUE_VIOLATION) {
                return self::TAKEN;
            }
            throw $exception;
        }

        return $accepted ? self::ACCEPTED : self::TAKEN;
    }

    /**
     * My deliveries: active first, then finished ones.
     *
     * @return array{active: list<array<string, mixed>>, past: list<array<string, mixed>>}
     */
    public function deliveries(int $helperId): array
    {
        $active = [];
        $past = [];
        foreach ($this->assignments->tasksOfHelper($helperId) as $delivery) {
            if (RequestStatus::isActive($delivery['status'])) {
                $active[] = $delivery;
            } else {
                $past[] = $delivery;
            }
        }

        return ['active' => $active, 'past' => $past];
    }

    /**
     * The delivery page, only for the helper who accepted the request.
     *
     * @return array<string, mixed>|null
     */
    public function delivery(int $helperId, int $requestId): ?array
    {
        $delivery = $this->assignments->findTask($requestId, $helperId);
        if ($delivery === null) {
            return null;
        }

        $delivery['items'] = $this->requests->itemsOf($requestId);
        $delivery['stores'] = $this->requests->storesOf($requestId);
        $delivery['store_ids'] = array_map(fn (array $store): int => (int) $store['id'], $delivery['stores']);
        $delivery['all_stores'] = count($delivery['store_ids']) === count($this->stores->ids());
        $delivery['checklist_complete'] = ChecklistRules::isComplete($delivery['items']);
        $delivery['nothing_available'] = ChecklistRules::nothingAvailable($delivery['items']);

        return $delivery;
    }

    /**
     * US-10: saves the checklist (items not chosen yet stay "not handled").
     *
     * @param list<string> $submitted one outcome per item, in list order
     * @return array<string, string> errors per item; empty when saved
     */
    public function saveChecklist(int $helperId, int $requestId, array $submitted): array
    {
        $task = $this->delivery($helperId, $requestId);
        if ($task === null || $task['status'] !== RequestStatus::ACCEPTED) {
            return ['checklist' => 'The checklist can only be changed until the payment is reported.'];
        }

        $result = ChecklistRules::check($task['items'], $submitted);
        if ($result['errors'] !== []) {
            return $result['errors'];
        }

        $byId = [];
        foreach ($task['items'] as $index => $item) {
            $byId[(int) $item['id']] = $result['outcomes'][$index];
        }

        return $this->requests->saveOutcomes($requestId, $byId)
            ? []
            : ['checklist' => 'The checklist can only be changed until the payment is reported.'];
    }

    /**
     * US-12 / US-13: after paying at the till, the helper reports store and amount.
     * With a linked card that was scanned, Continente is asked to confirm the purchase (the card
     * number comes from the profile). Without a card, or when it was not scanned or not confirmed,
     * the amount is saved as not verified (no points), and the request still continues.
     *
     * @param array{store: string, amount: string, card_scanned: string} $input
     * @return array{errors: array<string, string>, outcome: ?string} outcome is one of the PAYMENT_ constants
     */
    public function reportPayment(int $helperId, int $requestId, array $input): array
    {
        $delivery = $this->delivery($helperId, $requestId);
        if ($delivery === null) {
            return ['errors' => ['payment' => 'This delivery does not exist.'], 'outcome' => null];
        }

        $result = $this->paymentRules->validate($input, $delivery);
        if ($result['errors'] !== []) {
            return ['errors' => $result['errors'], 'outcome' => null];
        }

        $card = $delivery['helper_card'];
        $outcome = self::PAYMENT_UNVERIFIED;
        if ($result['cardScanned']) {
            $outcome = $this->continente->confirmPurchase($card, $result['storeId'], $result['amount'])
                ? self::PAYMENT_CONFIRMED
                : self::PAYMENT_NOT_CONFIRMED;
        }

        // One unit: status "bought", the amount and (when confirmed) Continente's confirmation
        $saved = Transaction::run($this->db, function () use ($requestId, $result, $outcome, $card): bool {
            if (!$this->requests->markBought($requestId)) {
                return false; // reported at the same moment in another window
            }
            $verified = $outcome === self::PAYMENT_CONFIRMED;
            $this->assignments->setAmount($requestId, $result['amount'], $verified);
            if ($verified) {
                $this->tillTransactions->create($requestId, $result['storeId'], $card, $result['amount']);
            }

            return true;
        });

        return $saved
            ? ['errors' => [], 'outcome' => $outcome]
            : ['errors' => ['payment' => 'This payment has already been reported.'], 'outcome' => null];
    }

    /** First part of US-16: bought → delivered, only by the helper who accepted it. */
    /**
     * US-10: the store had none of the items. Only the accepted helper, only while accepted and only when
     * every item is skipped; the request ends as cancelled ("nothing_available"): no payment, no points.
     * Returns null when done, otherwise the reason it is not possible.
     */
    public function closeNothingAvailable(int $helperId, int $requestId): ?string
    {
        $delivery = $this->delivery($helperId, $requestId);
        if ($delivery === null) {
            return 'This delivery does not exist.';
        }
        if ($delivery['status'] !== RequestStatus::ACCEPTED) {
            return 'This request can no longer be closed this way.';
        }
        if (!ChecklistRules::nothingAvailable($delivery['items'])) {
            return 'Only possible when every item is skipped.';
        }

        // false when something changed at the same moment (e.g. an item saved as bought in another tab)
        return $this->requests->cancelNothingAvailable($requestId, $helperId) ? null : 'This request can no longer be closed this way.';
    }

    public function markDelivered(int $helperId, int $requestId): bool
    {
        return Transaction::run($this->db, function () use ($helperId, $requestId): bool {
            if (!$this->requests->markDelivered($requestId, $helperId)) {
                return false;
            }
            $this->assignments->setDelivered($requestId);

            return true;
        });
    }

    private function expireOverdue(): void
    {
        $this->requests->expireOpenBefore($this->clock->now());
    }

    /** @return list<int> */
    private function groupIdsOf(int $userId): array
    {
        return array_map(fn (array $group): int => (int) $group['id'], $this->groups->groupsOfMember($userId));
    }

    /** The store the helper is going to; their usual Continente when none (or an unknown one) is chosen. */
    private function chosenStore(int $helperId, ?int $storeId): array
    {
        $store = $storeId === null ? null : $this->stores->findById($storeId);
        if ($store === null) {
            $user = $this->users->findById($helperId);
            $store = $this->stores->findById((int) $user['home_store_id']);
        }

        return $store;
    }

    private static function coordinatesOf(array $store): Coordinates
    {
        return new Coordinates((float) $store['latitude'], (float) $store['longitude']);
    }
}
