<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;

/**
 * Rules for the helper feed and request detail (US-07/08, US-05, US-09). Pure: no database.
 *
 * A request is an array with at least: status, requester_id, deadline (timestamp text),
 * visible_to_all (bool), group_ids and store_ids (lists of ints), and for the distance
 * requester_latitude/longitude (null when not geocoded) and home_store_latitude/longitude.
 */
final class FeedRules
{
    public const TAB_GROUPS = 'groups';
    public const TAB_ALL = 'all';

    /**
     * May this helper see (and so accept) this request? Only open, unexpired requests
     * of other users that are shared with everyone or with one of the helper's groups.
     *
     * @param list<int> $helperGroupIds
     */
    public static function canSee(array $request, int $helperId, array $helperGroupIds, DateTimeImmutable $now): bool
    {
        return $request['status'] === RequestStatus::OPEN
            && (int) $request['requester_id'] !== $helperId
            && new DateTimeImmutable($request['deadline']) > $now
            && self::isSharedWith($request, $helperGroupIds);
    }

    /**
     * US-05: shared with everyone, or with at least one of the helper's groups.
     *
     * @param list<int> $helperGroupIds
     */
    public static function isSharedWith(array $request, array $helperGroupIds): bool
    {
        return $request['visible_to_all'] || self::sharedWithMyGroups($request, $helperGroupIds);
    }

    /** US-09: accepting is allowed exactly when the helper may see the request. */
    public static function canAccept(array $request, int $helperId, array $helperGroupIds, DateTimeImmutable $now): bool
    {
        return self::canSee($request, $helperId, $helperGroupIds, $now);
    }

    public static function allowsStore(array $request, int $storeId): bool
    {
        return in_array($storeId, $request['store_ids'], true);
    }

    /**
     * "My groups" = shared with a group the helper is in; "All open requests" = shared with everyone.
     * A request can be in both tabs.
     *
     * @param list<int> $helperGroupIds
     */
    public static function isInTab(array $request, string $tab, array $helperGroupIds): bool
    {
        return $tab === self::TAB_GROUPS
            ? self::sharedWithMyGroups($request, $helperGroupIds)
            : (bool) $request['visible_to_all'];
    }

    /**
     * The names of the helper's own groups this request is shared with, by name, for the card
     * in "My groups". Other groups of the requester are never shown: the helper is not in them.
     *
     * @param array<int, string> $helperGroups group id => name
     * @return list<string>
     */
    public static function sharedGroupNames(array $request, array $helperGroups): array
    {
        $names = [];
        foreach ($request['group_ids'] as $groupId) {
            if (isset($helperGroups[$groupId])) {
                $names[] = $helperGroups[$groupId];
            }
        }
        sort($names);

        return $names;
    }

    /** The requester's home; when the address could not be geocoded, their usual Continente. */
    public static function homeOf(array $request): Coordinates
    {
        if ($request['requester_latitude'] !== null && $request['requester_longitude'] !== null) {
            return new Coordinates((float) $request['requester_latitude'], (float) $request['requester_longitude']);
        }

        return new Coordinates((float) $request['home_store_latitude'], (float) $request['home_store_longitude']);
    }

    /**
     * Adds "distance_km" (from the store to the requester's home) and sorts nearest first.
     *
     * @param list<array<string, mixed>> $requests
     * @return list<array<string, mixed>>
     */
    public static function sortByDistance(array $requests, Coordinates $store): array
    {
        foreach ($requests as &$request) {
            $request['distance_km'] = Distance::km($store, self::homeOf($request));
        }
        unset($request);

        usort($requests, fn (array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);

        return $requests;
    }

    /** @param list<int> $helperGroupIds */
    private static function sharedWithMyGroups(array $request, array $helperGroupIds): bool
    {
        return array_intersect($request['group_ids'], $helperGroupIds) !== [];
    }
}
