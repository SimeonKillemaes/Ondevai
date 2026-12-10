<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Calls from OndeVai to Distill (contract section 4). The rest of the app does not know whether it
 * gets the real client (HttpDistillClient) or the fake one (FakeDistillClient), like Geocoder.
 * A contract error, or no answer at all, is thrown as a DistillException.
 */
interface DistillClient
{
    /**
     * 4.1 POST /guest-sessions.
     *
     * @param list<array<string, mixed>> $requests in the shape of 3.1
     * @return array{sessionId: string, url: string, linkExpiresAt: string, sessionMinutes: int}
     * @throws DistillException
     */
    public function createGuestSession(string $helperEmail, string $returnUrl, array $requests): array;

    /**
     * 4.2 GET /requests/{code}/lines. $helperEmail is always the request's accepted helper.
     *
     * @return array{code: string, status: string, sessionId: ?string, sentAt: ?string, match?: array<string, mixed>}
     * @throws DistillException
     */
    public function fetchRequestLines(string $helperEmail, string $code, int $timeoutSeconds): array;
}
