<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;

/**
 * Pure group rules (US-18, US-19, US-23, US-27), without the database, so each one
 * can be unit tested on its own.
 */
final class GroupRules
{
    public const NAME_MAX = 60;

    public const TYPE_PRIVATE = 'private';
    public const TYPE_PUBLIC = 'public';

    public const ROLE_ADMIN = 'admin';
    public const ROLE_MEMBER = 'member';

    public const INVITE_CODE_LENGTH = 12;

    /** At most this many words of a search are used (a longer search is no more useful). */
    public const SEARCH_MAX_WORDS = 5;

    /**
     * US-18: name required and at most 60 characters; type private or public.
     *
     * @return array<string, string> field => message; empty when valid
     */
    public static function validate(string $name, string $type): array
    {
        $errors = [];
        $name = trim($name);

        if ($name === '') {
            $errors['name'] = 'Give the group a name.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'The name can be at most ' . self::NAME_MAX . ' characters.';
        }

        if (!in_array($type, [self::TYPE_PRIVATE, self::TYPE_PUBLIC], true)) {
            $errors['type'] = 'Choose private or public.';
        }

        return $errors;
    }

    /**
     * US-27: who becomes admin when the admin leaves: the remaining member who joined first.
     * Two members who joined at the same moment: the lowest user id (so the choice is always the same).
     * Null when nobody remains: then the group is deleted.
     *
     * @param list<array{user_id: int, joined_at: string}> $remainingMembers
     */
    public static function nextAdmin(array $remainingMembers): ?int
    {
        $next = null;
        foreach ($remainingMembers as $member) {
            if ($next === null || self::joinedEarlier($member, $next)) {
                $next = $member;
            }
        }

        return $next === null ? null : (int) $next['user_id'];
    }

    /**
     * US-27: which of the leaver's open requests in this group get cancelled. A request stays when
     * it is also shared with everyone or with another group; only a request that would be shown to
     * nobody any more is cancelled.
     *
     * @param list<array{id: int, visible_to_all: bool, group_ids: list<int>}> $openRequests
     * @return list<int> ids of the requests to cancel
     */
    public static function requestsToCancel(array $openRequests, int $leftGroupId): array
    {
        $ids = [];
        foreach ($openRequests as $request) {
            $otherGroups = array_diff($request['group_ids'], [$leftGroupId]);
            if (!$request['visible_to_all'] && $otherGroups === []) {
                $ids[] = (int) $request['id'];
            }
        }

        return $ids;
    }

    /** US-19: an invite code has exactly 12 letters and digits; anything else is invalid without asking the database. */
    public static function isWellFormedInviteCode(string $code): bool
    {
        return preg_match('/^[A-Za-z0-9]{' . self::INVITE_CODE_LENGTH . '}$/', $code) === 1;
    }

    /**
     * US-23: the words of a search. Every word must appear somewhere in the name,
     * so "runners" or "matosinhos run" both find "Matosinhos Runners".
     *
     * @return list<string> empty when nothing was typed
     */
    public static function searchWords(string $query): array
    {
        $words = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, self::SEARCH_MAX_WORDS);
    }

    /** @param array{user_id: int, joined_at: string} $a */
    private static function joinedEarlier(array $a, array $b): bool
    {
        $joinedA = new DateTimeImmutable($a['joined_at']);
        $joinedB = new DateTimeImmutable($b['joined_at']);

        return $joinedA < $joinedB || ($joinedA == $joinedB && (int) $a['user_id'] < (int) $b['user_id']);
    }
}
