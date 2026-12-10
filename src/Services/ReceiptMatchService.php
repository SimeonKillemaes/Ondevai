<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;
use OndeVai\Api\ActingUser;
use OndeVai\Api\ApiError;
use OndeVai\Api\ApiException;
use OndeVai\Api\ApiFormat;
use OndeVai\Core\Transaction;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\ReceiptCheckRepository;
use OndeVai\Repositories\ReceiptMatchRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use PDO;
use PDOException;

/**
 * Contract 3.2 (US-32): a receipt match from Distill, after the body passed ReceiptMatchValidator.
 *
 * Everything happens in ONE transaction with the request row locked (SELECT … FOR UPDATE), so two
 * sends for the same request are handled one after the other. The checks run in the order of the
 * contract's error table; the first that fails throws an ApiException, the transaction is rolled back,
 * and nothing is changed. The unique line_id in the database backs up line_already_used.
 */
final class ReceiptMatchService
{
    private const UNIQUE_VIOLATION = '23505';

    public function __construct(
        private readonly PDO $db,
        private readonly ReceiptMatchRepository $matches,
        private readonly RequestRepository $requests,
        private readonly AssignmentRepository $assignments,
        private readonly StoreRepository $stores,
        private readonly ?ReceiptCheckRepository $checks = null,   // to remember refusals (step 6)
    ) {
    }

    /**
     * @param array<string, mixed> $body a body that passed ReceiptMatchValidator
     * @return array{code: string, status: string, amountCents: int, amountVerified: bool, receivedAt: string}
     * @throws ApiException
     */
    public function match(ActingUser $actingUser, string $code, array $body): array
    {
        // 403 not_connected: only for a connected Distill member (use case 1); a guest needs no connection
        if ($body['source'] === 'distill_member' && !$actingUser->hasConnection) {
            throw new ApiException(ApiError::NotConnected);
        }

        try {
            try {
                return Transaction::run($this->db, fn (): array => $this->checkAndSave($actingUser, $code, $body));
            } catch (PDOException $exception) {
                // Two sends for different requests with the same lineId at the same moment: the unique index decides
                if ($exception->getCode() === self::UNIQUE_VIOLATION && str_contains($exception->getMessage(), 'line_id')) {
                    throw new ApiException(ApiError::LineAlreadyUsed);
                }
                throw $exception;
            }
        } catch (ApiException $refused) {
            $this->rememberRefusal($code, $refused->error);
            throw $refused;
        }
    }

    /**
     * After the rollback: save why a receipt was refused, so the helper sees the reason on the task page
     * (US-37). Only for refusals about the receipt itself (ReceiptRefusalText::RECORDED_CODES).
     */
    private function rememberRefusal(string $code, ApiError $error): void
    {
        if ($this->checks !== null && in_array($error->value, ReceiptRefusalText::RECORDED_CODES, true)) {
            $this->checks->recordRefusal($code, $error->value);
        }
    }

    /** @param array<string, mixed> $body */
    private function checkAndSave(ActingUser $actingUser, string $code, array $body): array
    {
        // 404 request_not_found, 403 not_the_helper
        $request = $this->matches->lockRequest($code) ?? throw new ApiException(ApiError::RequestNotFound);
        $requestId = (int) $request['id'];
        if ($request['helper_id'] === null || $actingUser->userId === null || (int) $request['helper_id'] !== $actingUser->userId) {
            throw new ApiException(ApiError::NotTheHelper);
        }

        // 409 request_not_accepted / already_matched, then receipt_already_used
        $current = $this->matches->matchOf($requestId);
        $this->checkStatus($request['status'], $current, $body['receiptReference']);
        $this->matches->lockReceiptReference($body['receiptReference']);
        if ($this->matches->referenceUsedWithOtherSend($body['receiptReference'], $body['sendId'])) {
            throw new ApiException(ApiError::ReceiptAlreadyUsed);
        }

        // 400 items_incomplete, 422 nothing_bought, 422 brand_rule_broken
        $items = $body['items'];
        $requestItems = $this->matches->itemsOf($requestId);
        if (ReceiptMatchRules::itemsIncomplete($items, array_keys($requestItems))) {
            throw new ApiException(ApiError::ItemsIncomplete);
        }
        if (ReceiptMatchRules::nothingBought($items, $body['totalCents'])) {
            throw new ApiException(ApiError::NothingBought);
        }
        if (ReceiptMatchRules::brandRuleBroken($items, $requestItems)) {
            throw new ApiException(ApiError::BrandRuleBroken);
        }

        // 409 line_already_used
        $lineIds = [];
        foreach ($items as $item) {
            foreach ($item['lines'] as $line) {
                $lineIds[] = $line['lineId'];
            }
        }
        if ($this->matches->lineUsedElsewhere($lineIds, $requestId)) {
            throw new ApiException(ApiError::LineAlreadyUsed);
        }

        // 422 purchase_time_missing, store_unknown, store_not_allowed, purchased_before_acceptance
        if ($body['purchaseDate'] === null || $body['purchaseTime'] === null) {
            throw new ApiException(ApiError::PurchaseTimeMissing);
        }
        $storeId = StoreNameMatcher::find($body['storeName'], $this->stores->all())
            ?? throw new ApiException(ApiError::StoreUnknown);
        if (!in_array($storeId, $this->matches->storeIdsOf($requestId), true)) {
            throw new ApiException(ApiError::StoreNotAllowed);
        }
        $purchasedAt = ReceiptMatchRules::purchasedAt($body['purchaseDate'], $body['purchaseTime']);
        if (ReceiptMatchRules::purchasedBeforeAcceptance($purchasedAt, new DateTimeImmutable((string) $request['accepted_at']))) {
            throw new ApiException(ApiError::PurchasedBeforeAcceptance);
        }

        // Every check passed: save (or replace) the match, the lines and the item results
        $saved = $this->matches->save($requestId, [
            'receipt_reference' => $body['receiptReference'],
            'send_id' => $body['sendId'],
            'source' => $body['source'],
            'store_id' => $storeId,
            'store_name_read' => $body['storeName'],
            'purchased_at' => $purchasedAt->format(DATE_ATOM),
            'receipt_total' => Money::fromCents($body['receiptTotalCents']),
            'total' => Money::fromCents($body['totalCents']),
        ], $current === null ? null : (int) $current['id']);

        foreach ($items as $item) {
            foreach ($item['lines'] as $line) {
                $this->matches->addLine($saved['id'], [
                    'request_item_id' => $item['itemId'],
                    'line_id' => $line['lineId'],
                    'name' => $line['name'],
                    'brand' => $line['brand'],
                    'quantity' => (string) $line['quantity'],
                    'unit' => $line['unit'],
                    'unit_price' => Money::fromCents($line['unitPriceCents']),
                    'price' => Money::fromCents($line['priceCents']),
                ]);
            }
        }
        foreach (ReceiptMatchRules::itemPrices($items) as $itemId => $cents) {
            $outcome = $this->outcomeOf($items, $itemId);
            $this->matches->setItemResult($itemId, $requestId, $outcome, $cents === null ? null : Money::fromCents($cents));
        }

        // accepted → bought (a retry while bought keeps it bought); the amount counts as verified
        if ($request['status'] === RequestStatus::ACCEPTED) {
            $this->requests->markBought($requestId);
        }
        $this->assignments->setReceiptCheckedAmount($requestId, Money::fromCents($body['totalCents']));

        return [
            'code' => trim((string) $request['code']),
            'status' => RequestStatus::BOUGHT,
            'amountCents' => $body['totalCents'],
            'amountVerified' => true,
            'receivedAt' => ApiFormat::timestamp($saved['received_at']),
        ];
    }

    /**
     * accepted → go on. bought with this receipt → a retry (go on; a different sendId is caught next
     * as receipt_already_used). bought with another receipt, or paid at the simulated till (no match):
     * already_matched. Any other status: request_not_accepted.
     *
     * @param array{receipt_reference: string}|null $current
     */
    private function checkStatus(string $status, ?array $current, string $receiptReference): void
    {
        if ($status === RequestStatus::ACCEPTED) {
            return;
        }
        if ($status !== RequestStatus::BOUGHT) {
            throw new ApiException(ApiError::RequestNotAccepted);
        }
        if ($current === null || $current['receipt_reference'] !== $receiptReference) {
            throw new ApiException(ApiError::AlreadyMatched);
        }
    }

    /** @param list<array{itemId: int, outcome: string}> $items */
    private function outcomeOf(array $items, int $itemId): string
    {
        foreach ($items as $item) {
            if ($item['itemId'] === $itemId) {
                return $item['outcome'];
            }
        }

        return 'skipped';
    }
}
