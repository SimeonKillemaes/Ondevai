<?php

declare(strict_types=1);

namespace OndeVai\Controllers\Api;

use OndeVai\Api\ActingUser;
use OndeVai\Api\ApiError;
use OndeVai\Api\ApiException;
use OndeVai\Api\ApiFormat;
use OndeVai\Api\ApiRequest;
use OndeVai\Api\ApiResponse;
use OndeVai\Repositories\HelperRequestRepository;
use OndeVai\Services\Money;

/**
 * 3.1 GET /api/v1/helpers/me/requests?status=accepted and 3.3 GET /api/v1/requests/{code}
 * (contract section 3). The partner key was already checked by the ApiKernel (401 before this runs).
 * Both are read-only: nothing is changed in the database.
 */
final class HelperRequestsController
{
    public function __construct(private readonly HelperRequestRepository $requests)
    {
    }

    /** 3.1, checks in this order: header → status → connection; then the list (maybe empty). */
    public function accepted(ApiRequest $request): ApiResponse
    {
        $actingUser = $request->requireActingUserHeader();                    // 400 invalid_body

        if (($request->query['status'] ?? null) !== 'accepted') {             // the only allowed value
            throw new ApiException(ApiError::InvalidBody, 'The status must be "accepted".');
        }

        $helperId = self::connectedUserId($actingUser);                       // 403 not_connected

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

        return ApiResponse::json(['requests' => array_map(fn (array $row): array => [
            'code' => trim($row['code']),
            'status' => $row['status'],
            'requesterFirstName' => $row['requester_first_name'],
            'acceptedAt' => ApiFormat::timestamp($row['accepted_at']),
            'deadline' => ApiFormat::timestamp($row['deadline']),
            'allowedStores' => $stores[(int) $row['id']] ?? [],
            'items' => $items[(int) $row['id']] ?? [],
        ], $rows)]);
    }

    /**
     * 3.3, checks in this order: header → connection → request exists → acting user is its helper.
     * The helper may see the request in every status (also after it was bought or closed).
     */
    public function status(ApiRequest $request, string $code): ApiResponse
    {
        $actingUser = $request->requireActingUserHeader();                    // 400 invalid_body
        $userId = self::connectedUserId($actingUser);                         // 403 not_connected

        $row = $this->requests->statusByCode($code)
            ?? throw new ApiException(ApiError::RequestNotFound);             // 404

        if ($row['helper_id'] === null || (int) $row['helper_id'] !== $userId) {
            throw new ApiException(ApiError::NotTheHelper);                   // 403, also for the requester
        }

        return ApiResponse::json([
            'code' => trim($row['code']),
            'status' => $row['status'],
            'requesterFirstName' => $row['requester_first_name'],
            'amountCents' => Money::toCentsOrNull($row['amount']),         // null until bought
            'repaid' => $row['repaid'] === true || $row['repaid'] === 't',   // the requester confirmed payment
            'updatedAt' => ApiFormat::timestamp($row['updated_at']),
        ]);
    }

    /** The OndeVai user id, or 403 not_connected (also when no OndeVai account has that email). */
    private static function connectedUserId(ActingUser $actingUser): int
    {
        if (!$actingUser->hasConnection || $actingUser->userId === null) {
            throw new ApiException(ApiError::NotConnected);
        }

        return $actingUser->userId;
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
