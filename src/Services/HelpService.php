<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Clock;
use OndeVai\Core\Transaction;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
use PDO;
use PDOException;

/**
 * The helper's side (flow 3): feed, accept, My tasks, checklist, amount without a card, delivered.
 * Status changes go through RequestRepository as atomic "WHERE status = …" updates.
 */
final class HelpService
{
    private const UNIQUE_VIOLATION = '23505';

    public const ACCEPTED = 'accepted';
    public const TAKEN = 'taken';        // someone else was first (or it is no longer open)
    public const NOT_FOUND = 'not_found';

    public function __construct(
        private readonly PDO $db,
        private readonly RequestRepository $requests,
        private readonly AssignmentRepository $assignments,
        private readonly StoreRepository $stores,
        private readonly GroupRepository $groups,
        private readonly UserRepository $users,
        private readonly Clock $clock,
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

    /** @return array{active: list<array<string, mixed>>, past: list<array<string, mixed>>} */
    public function tasks(int $helperId): array
    {
        $active = [];
        $past = [];
        foreach ($this->assignments->tasksOfHelper($helperId) as $task) {
            if (RequestStatus::isActive($task['status'])) {
                $active[] = $task;
            } else {
                $past[] = $task;
            }
        }

        return ['active' => $active, 'past' => $past];
    }

    /**
     * The task page, only for the helper who accepted the request.
     *
     * @return array<string, mixed>|null
     */
    public function task(int $helperId, int $requestId): ?array
    {
        $task = $this->assignments->findTask($requestId, $helperId);
        if ($task === null) {
            return null;
        }

        $task['items'] = $this->requests->itemsOf($requestId);
        $task['stores'] = $this->requests->storeNamesOf($requestId);
        $task['store_ids'] = $this->requests->storeIdsOf($requestId);
        $task['checklist_complete'] = ChecklistRules::isComplete($task['items']);

        return $task;
    }

    /**
     * US-10: saves the checklist (items not chosen yet stay "not handled").
     *
     * @param list<string> $submitted one outcome per item, in list order
     * @return array<string, string> errors per item; empty when saved
     */
    public function saveChecklist(int $helperId, int $requestId, array $submitted): array
    {
        $task = $this->task($helperId, $requestId);
        if ($task === null || $task['status'] !== RequestStatus::ACCEPTED) {
            return ['checklist' => 'The checklist can only be changed until checkout.'];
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
            : ['checklist' => 'The checklist can only be changed until checkout.'];
    }

    /**
     * US-13: a helper without a card types the amount; it is not verified, so no points.
     *
     * @return array<string, string> errors; empty when saved
     */
    public function enterAmountWithoutCard(int $helperId, int $requestId, string $amountInput): array
    {
        $task = $this->task($helperId, $requestId);
        if ($task === null || $task['status'] !== RequestStatus::ACCEPTED) {
            return ['amount' => 'The amount can only be entered once, right after shopping.'];
        }
        if ($task['helper_card'] !== null) {
            return ['amount' => 'You have a Cartão Continente linked: pay at the till so the amount is verified.'];
        }
        if (!$task['checklist_complete']) {
            return ['amount' => 'Handle every item on the checklist first.'];
        }

        $amount = TillValidator::parseAmount($amountInput);
        if ($amount === null || (float) $amount <= 0 || (float) $amount > TillValidator::AMOUNT_MAX) {
            return ['amount' => 'Enter the amount in euros (more than €0, at most €1,000), for example 23,47.'];
        }

        $saved = Transaction::run($this->db, function () use ($requestId, $amount): bool {
            if (!$this->requests->markBought($requestId)) {
                return false;
            }
            $this->assignments->setAmount($requestId, $amount, false);

            return true;
        });

        return $saved ? [] : ['amount' => 'This request has already been paid.'];
    }

    /** First part of US-16: bought → delivered, only by the helper who accepted it. */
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
