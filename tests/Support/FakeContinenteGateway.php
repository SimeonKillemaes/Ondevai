<?php

declare(strict_types=1);

namespace OndeVai\Tests\Support;

use OndeVai\Services\ContinenteGateway;

/**
 * For tests: a Continente that answers yes or no as told, and remembers what it was asked,
 * so a test can check when Continente is (not) asked.
 */
final class FakeContinenteGateway implements ContinenteGateway
{
    /** @var list<array{card: string, store: int, amount: string}> */
    public array $calls = [];

    public function __construct(private readonly bool $confirms = true)
    {
    }

    public function confirmPurchase(string $cardNumber, int $storeId, string $amount): bool
    {
        $this->calls[] = ['card' => $cardNumber, 'store' => $storeId, 'amount' => $amount];

        return $this->confirms;
    }
}
