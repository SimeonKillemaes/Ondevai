<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;

/** A new request that passed every rule, ready to be saved. */
final class RequestDraft
{
    /**
     * @param list<array{product: string, brand: ?string, quantity: int, rule: string}> $items
     * @param list<int> $storeIds
     * @param ?string $estimatedTotal decimal as text, e.g. "12.50" (exact, no rounding errors)
     * @param list<int> $groupIds
     */
    public function __construct(
        public readonly array $items,
        public readonly array $storeIds,
        public readonly DateTimeImmutable $deadline,
        public readonly ?string $estimatedTotal,
        public readonly bool $visibleToAll,
        public readonly array $groupIds,
    ) {
    }
}
