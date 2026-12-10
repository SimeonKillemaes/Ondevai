<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Api\ApiFormat;
use OndeVai\Repositories\HelperRequestRepository;

/**
 * The requests a helper has accepted, in the shape of contract 3.1. Used by the API (3.1) and for the
 * "requests" of a guest session (4.1), so both always send exactly the same fields.
 */
final class AcceptedRequestList
{
    public function __construct(private readonly HelperRequestRepository $requests)
    {
    }

    /** @return list<array<string, mixed>> */
    public function forHelper(int $helperId): array
    {
        return array_column($this->forHelperWithIds($helperId), 'request');
    }

    /**
     * The same list, each request next to its OndeVai id (the API never shows the id).
     *
     * @return list<array{id: int, request: array<string, mixed>}>
     */
    public function forHelperWithIds(int $helperId): array
    {
        $rows = $this->requests->acceptedByHelper($helperId);
        $ids = array_map(fn (array $row): int => (int) $row['id'], $rows);
        $stores = self::groupByRequest($this->requests->storesOf($ids), fn (array $store): array => [
            'id' => (int) $store['id'],
            'name' => $store['name'],
        ]);
        $items = self::groupByRequest($this->requests->itemsOf($ids), fn (array $item): array => [
            'itemId' => (int) $item['id'],
            'position' => (int) $item['position'],
            'product' => $item['product'],
            'brand' => $item['brand'],
            'rule' => $item['rule'],
            'quantity' => (int) $item['quantity'],
        ]);

        return array_map(fn (array $row): array => ['id' => (int) $row['id'], 'request' => [
            'code' => trim($row['code']),
            'status' => $row['status'],
            'requesterFirstName' => $row['requester_first_name'],
            'acceptedAt' => ApiFormat::timestamp($row['accepted_at']),
            'deadline' => ApiFormat::timestamp($row['deadline']),
            'allowedStores' => $stores[(int) $row['id']] ?? [],
            'items' => $items[(int) $row['id']] ?? [],
        ]], $rows);
    }

    /**
     * Rows of several requests → [request id => list of shaped rows].
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, list<array<string, mixed>>>
     */
    private static function groupByRequest(array $rows, callable $shape): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['request_id']][] = $shape($row);
        }

        return $grouped;
    }
}
