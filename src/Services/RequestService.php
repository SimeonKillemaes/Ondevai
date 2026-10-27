<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Clock;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use RuntimeException;

/**
 * Requests from the requester's side (US-02 to US-06, US-14, US-22).
 * All status changes of a request go through this class.
 */
final class RequestService
{
    private const CODE_ATTEMPTS = 5;

    public function __construct(
        private readonly RequestRepository $requests,
        private readonly StoreRepository $stores,
        private readonly GroupRepository $groups,
        private readonly Clock $clock,
        private readonly RequestValidator $validator = new RequestValidator(),
        private readonly RequestCodeGenerator $codes = new RequestCodeGenerator(),
    ) {
    }

    /**
     * Checks every rule and saves the request with its items, stores and groups
     * in one transaction.
     *
     * @param array{
     *     items: list<array{product: string, brand: string, quantity: string, rule: string}>,
     *     stores: list<string>, deadline: string, estimated_total: string, everyone: bool, groups: list<string>
     * } $input
     * @return array{errors: array<string, string>, requestId: ?int}
     */
    public function create(int $requesterId, array $input): array
    {
        $memberGroupIds = array_map(fn (array $group): int => (int) $group['id'], $this->groups->groupsOfMember($requesterId));

        $result = $this->validator->validate($input, $this->stores->ids(), $memberGroupIds, $this->clock->now());
        if ($result['draft'] === null) {
            return ['errors' => $result['errors'], 'requestId' => null];
        }

        $requestId = $this->requests->create($requesterId, $result['draft'], $this->newCode());

        return ['errors' => [], 'requestId' => $requestId];
    }

    /**
     * My requests: active ones first (nearest deadline first), then past ones (newest first).
     *
     * @return array{active: list<array<string, mixed>>, past: list<array<string, mixed>>}
     */
    public function listForRequester(int $requesterId): array
    {
        $this->expireOverdue();

        // The repository already sorts: nearest deadline first, then newest first
        $active = [];
        $past = [];
        foreach ($this->requests->listByRequester($requesterId) as $request) {
            if (RequestStatus::isActive($request['status'])) {
                $active[] = $request;
            } else {
                $past[] = $request;
            }
        }

        return ['active' => $active, 'past' => $past];
    }

    /**
     * One request with items, stores and groups, but only for its own requester.
     * Null for anyone else, so the page can answer "not found".
     *
     * @return array<string, mixed>|null
     */
    public function findForRequester(int $requesterId, int $requestId): ?array
    {
        $this->expireOverdue();

        $request = $this->requests->findForRequester($requestId, $requesterId);
        if ($request === null) {
            return null;
        }

        $request['items'] = $this->requests->itemsOf($requestId);
        $request['stores'] = $this->requests->storeNamesOf($requestId);
        $request['groups'] = $this->requests->groupNamesOf($requestId);

        return $request;
    }

    /** US-22: only the requester, and only while the request is open. */
    public function cancel(int $requesterId, int $requestId): bool
    {
        $this->expireOverdue();

        return $this->requests->cancelOpenByRequester($requestId, $requesterId);
    }

    /**
     * US-06, checked when requests are read (no cron job needed on the free host).
     * Returns how many requests became expired.
     */
    public function expireOverdue(): int
    {
        return $this->requests->expireOpenBefore($this->clock->now());
    }

    private function newCode(): string
    {
        // 32^8 ≈ 1 trillion codes, so a clash is extremely rare; the database's unique rule is the final guard
        for ($attempt = 0; $attempt < self::CODE_ATTEMPTS; $attempt++) {
            $code = $this->codes->generate();
            if (!$this->requests->codeExists($code)) {
                return $code;
            }
        }

        throw new RuntimeException('Could not find a free request code.');
    }
}
