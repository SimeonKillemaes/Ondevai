<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Clock;
use OndeVai\Core\Transaction;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use PDO;
use RuntimeException;

/**
 * Groups (flow 5): create (US-18), join with an invite link (US-19), find and join a public
 * group (US-23) and leave (US-27). A group's page and requests are only for its members.
 */
final class GroupService
{
    private const CODE_ATTEMPTS = 5;
    public const SEARCH_LIMIT = 20;

    // Outcomes of joining
    public const JOINED = 'joined';
    public const ALREADY_MEMBER = 'already_member';
    public const NOT_FOUND = 'not_found';

    // Outcomes of leaving
    public const LEFT = 'left';
    public const GROUP_DELETED = 'group_deleted';
    public const NOT_MEMBER = 'not_member';

    public function __construct(
        private readonly PDO $db,
        private readonly GroupRepository $groups,
        private readonly RequestRepository $requests,
        private readonly Clock $clock,
        private readonly InviteCodeGenerator $codes = new InviteCodeGenerator(),
    ) {
    }

    /**
     * US-18: the creator becomes admin. Every group gets an invite code (the database requires one);
     * only for a private group is the link shown.
     *
     * @param array{name: string, type: string} $input
     * @return array{errors: array<string, string>, groupId: ?int}
     */
    public function create(int $userId, array $input): array
    {
        $errors = GroupRules::validate($input['name'], $input['type']);
        if ($errors !== []) {
            return ['errors' => $errors, 'groupId' => null];
        }

        $groupId = $this->groups->create(trim($input['name']), $input['type'], $this->newInviteCode(), $userId);

        return ['errors' => [], 'groupId' => $groupId];
    }

    /**
     * My groups, each with the number of requests I can bring along there.
     *
     * @return list<array<string, mixed>>
     */
    public function myGroups(int $userId): array
    {
        return $this->groups->myGroups($userId, $this->clock->now());
    }

    /**
     * The group page: only for members. Null for everyone else, so the page answers "not found"
     * (also after leaving, also via a direct URL).
     *
     * @return array{group: array<string, mixed>, members: list<array<string, mixed>>, requests: list<array<string, mixed>>}|null
     */
    public function page(int $userId, int $groupId): ?array
    {
        $group = $this->groups->findForMember($groupId, $userId);
        if ($group === null) {
            return null;
        }

        return [
            'group' => $group,
            'members' => $this->groups->membersOf($groupId),
            'requests' => $this->requests->openForGroup($groupId, $this->clock->now()),
        ];
    }

    /**
     * US-19: the group behind an invite link, or null when the code is invalid.
     *
     * @return array{id: int, name: string, type: string, member_count: int}|null
     */
    public function findByInviteCode(string $code): ?array
    {
        if (!GroupRules::isWellFormedInviteCode($code)) {
            return null;
        }

        return $this->groups->findByInviteCode($code);
    }

    /**
     * US-19: joining twice has no effect (ALREADY_MEMBER).
     *
     * @return array{outcome: string, groupId: ?int}
     */
    public function joinByInviteCode(int $userId, string $code): array
    {
        $group = $this->findByInviteCode($code);
        if ($group === null) {
            return ['outcome' => self::NOT_FOUND, 'groupId' => null];
        }

        $added = $this->groups->addMember((int) $group['id'], $userId);

        return ['outcome' => $added ? self::JOINED : self::ALREADY_MEMBER, 'groupId' => (int) $group['id']];
    }

    /**
     * US-23: public groups whose name contains every typed word; nothing when nothing was typed.
     *
     * @return list<array<string, mixed>>
     */
    public function searchPublic(int $userId, string $query): array
    {
        $words = GroupRules::searchWords($query);

        return $words === [] ? [] : $this->groups->searchPublic($words, $userId, self::SEARCH_LIMIT);
    }

    /** US-23: one click on a search result. A private group can never be joined this way. */
    public function joinPublic(int $userId, int $groupId): string
    {
        $group = $this->groups->find($groupId);
        if ($group === null || $group['type'] !== GroupRules::TYPE_PUBLIC) {
            return self::NOT_FOUND;
        }

        return $this->groups->addMember($groupId, $userId) ? self::JOINED : self::ALREADY_MEMBER;
    }

    /**
     * US-27, the confirmation page: what will happen when this member leaves.
     *
     * @return array{group: array<string, mixed>, toCancel: list<array<string, mixed>>, isLastMember: bool}|null
     */
    public function leavePreview(int $userId, int $groupId): ?array
    {
        $this->requests->expireOpenBefore($this->clock->now());

        $group = $this->groups->findForMember($groupId, $userId);
        if ($group === null) {
            return null;
        }

        $open = $this->requests->openOfRequesterInGroup($userId, $groupId);
        $cancelIds = GroupRules::requestsToCancel($open, $groupId);

        return [
            'group' => $group,
            'toCancel' => array_values(array_filter($open, fn (array $request): bool => in_array($request['id'], $cancelIds, true))),
            'isLastMember' => (int) $group['member_count'] === 1,
        ];
    }

    /**
     * US-27: leave in one transaction (all or nothing):
     *  1. the leaver's open requests are no longer shared with this group;
     *     those that nobody can see any more are cancelled (no_visibility_left);
     *  2. the membership is removed;
     *  3. the admin role goes to the longest-standing member, or the group is deleted when nobody is left.
     * Requests that were already accepted are not touched.
     *
     * @return array{outcome: string, cancelled: int} outcome is LEFT, GROUP_DELETED or NOT_MEMBER
     */
    public function leave(int $userId, int $groupId): array
    {
        $this->requests->expireOpenBefore($this->clock->now());

        return Transaction::run($this->db, function () use ($userId, $groupId): array {
            if (!$this->groups->lock($groupId)) {
                return ['outcome' => self::NOT_MEMBER, 'cancelled' => 0];
            }

            $members = $this->groups->membersOf($groupId);
            $leaver = $this->findMember($members, $userId);
            if ($leaver === null) {
                return ['outcome' => self::NOT_MEMBER, 'cancelled' => 0];
            }

            $open = $this->requests->openOfRequesterInGroup($userId, $groupId, lock: true);
            foreach ($open as $request) {
                $this->requests->unlinkGroup((int) $request['id'], $groupId);
            }
            $cancelled = 0;
            foreach (GroupRules::requestsToCancel($open, $groupId) as $requestId) {
                $cancelled += $this->requests->cancelWithNoVisibilityLeft($requestId) ? 1 : 0;
            }

            $this->groups->removeMember($groupId, $userId);

            $remaining = array_values(array_filter($members, fn (array $member): bool => (int) $member['user_id'] !== $userId));
            $nextAdmin = GroupRules::nextAdmin($remaining);
            if ($nextAdmin === null) {
                $this->groups->delete($groupId);
                return ['outcome' => self::GROUP_DELETED, 'cancelled' => $cancelled];
            }
            if ($leaver['role'] === GroupRules::ROLE_ADMIN) {
                $this->groups->makeAdmin($groupId, $nextAdmin);
            }

            return ['outcome' => self::LEFT, 'cancelled' => $cancelled];
        });
    }

    /** @param list<array<string, mixed>> $members */
    private function findMember(array $members, int $userId): ?array
    {
        foreach ($members as $member) {
            if ((int) $member['user_id'] === $userId) {
                return $member;
            }
        }

        return null;
    }

    private function newInviteCode(): string
    {
        // 56^12 possible codes, so a clash is extremely rare; the database's unique rule is the final guard
        for ($attempt = 0; $attempt < self::CODE_ATTEMPTS; $attempt++) {
            $code = $this->codes->generate();
            if (!$this->groups->inviteCodeExists($code)) {
                return $code;
            }
        }

        throw new RuntimeException('Could not find a free invite code.');
    }
}
