<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * "Continente confirmation – simulation". Confirms every well-formed purchase on a card,
 * as Continente would when the helper scanned their card at the till.
 * (A helper who forgot to scan does not ask Continente at all: see BringAlongService.)
 */
final class SimulatedContinenteGateway implements ContinenteGateway
{
    public const LABEL = 'Continente confirmation – simulation';

    public function confirmPurchase(string $cardNumber, int $storeId, string $amount): bool
    {
        return preg_match('/^\d{13}$/', $cardNumber) === 1
            && $storeId > 0
            && is_numeric($amount)
            && (float) $amount > 0;
    }
}
