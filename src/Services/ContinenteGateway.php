<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Continente's side: "did this card pay this amount at this store?".
 * In the MVP this is SimulatedContinenteGateway (OndeVai has no access to Continente's
 * real systems); a real API could replace it without changing the rest of the app.
 */
interface ContinenteGateway
{
    /** True when Continente confirms the purchase on this card. */
    public function confirmPurchase(string $cardNumber, int $storeId, string $amount): bool;
}
