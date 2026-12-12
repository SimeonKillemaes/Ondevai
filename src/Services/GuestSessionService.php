<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Transaction;
use OndeVai\Repositories\GuestSessionRepository;
use OndeVai\Repositories\ReceiptCheckRepository;
use PDO;

/**
 * Contract 4.1 (US-34): "Upload receipt" starts a guest session at Distill, and the return page after it.
 * The query parameters of the return page only choose a message; the request's status always comes
 * from OndeVai's own database.
 */
final class GuestSessionService
{
    public const RESULTS = ['sent', 'expired', 'cancelled', 'not_accepted'];
    /** Distill refuses a session with more requests (contract 4.1, draft 0.6) */
    public const MAX_REQUESTS = 10;

    private const START_ERRORS = [
        'reading_limit_reached' => "You have used today's 20 receipt readings. Report the payment instead.",
        'partner_limit_reached' => 'Receipt reading is not available for the rest of today. Report the payment instead.',
        DistillException::UNAVAILABLE => 'Distill is not available right now. Try again, or report the payment instead.',
    ];
    private const GENERAL_ERROR = 'Something went wrong on our side. Report the payment instead.';

    public function __construct(
        private readonly PDO $db,
        private readonly DistillClient $client,
        private readonly AcceptedRequestList $acceptedRequests,
        private readonly GuestSessionRepository $sessions,
        private readonly ReceiptCheckRepository $checks,
        private readonly ReceiptLookupService $lookups,
        private readonly string $appBaseUrl,     // DistillConfig::appBaseUrl(), never the Host header
        private readonly string $guestOrigin,    // where Distill's link may point (DistillConfig::guestOrigin())
    ) {
    }

    /**
     * The requests to send in one session (contract 4.1): the task page's request first, then the most
     * recently accepted ones, at most MAX_REQUESTS in all.
     *
     * @param list<array{id: int, request: array<string, mixed>}> $accepted
     * @return list<array{id: int, request: array<string, mixed>}>
     */
    public static function forSession(array $accepted, int $taskPageRequestId): array
    {
        $taskPage = array_values(array_filter($accepted, fn (array $row): bool => $row['id'] === $taskPageRequestId));
        $others = array_values(array_filter($accepted, fn (array $row): bool => $row['id'] !== $taskPageRequestId));
        // newest acceptance first; acceptedAt is always in the same format (ApiFormat), so text order is time order
        usort($others, fn (array $a, array $b): int => [$b['request']['acceptedAt'], $b['id']] <=> [$a['request']['acceptedAt'], $a['id']]);

        return array_slice([...$taskPage, ...$others], 0, self::MAX_REQUESTS);
    }

    /**
     * Starts a session for the requests the helper has accepted (at most MAX_REQUESTS); $requestId is the task page.
     *
     * @return array{url: ?string, error: ?string} the link to redirect to, or the message to show
     */
    public function start(int $helperId, int $requestId): array
    {
        $request = $this->checks->requestForLookup($requestId);
        if ($request === null || (int) $request['helper_id'] !== $helperId) {
            return ['url' => null, 'error' => 'This request is no longer waiting for a receipt.'];
        }
        $helperEmail = $request['helper_email'];                                // X-Acting-User = the helper

        $accepted = $this->acceptedRequests->forHelperWithIds($helperId);
        if (!in_array($requestId, array_column($accepted, 'id'), true)) {
            return ['url' => null, 'error' => 'This request is no longer waiting for a receipt.'];
        }
        $accepted = self::forSession($accepted, $requestId);
        $requestIds = array_column($accepted, 'id');

        $returnUrl = $this->appBaseUrl . '/deliveries/' . $requestId;          // no query string of its own
        try {
            $session = $this->client->createGuestSession($helperEmail, $returnUrl, array_column($accepted, 'request'));
        } catch (DistillException $exception) {
            return ['url' => null, 'error' => self::START_ERRORS[$exception->errorCode] ?? self::GENERAL_ERROR];
        }

        // Only ever send the helper to Distill itself (or our fake page in fake mode), never elsewhere
        if (!str_starts_with($session['url'], $this->guestOrigin . '/')) {
            error_log('Guest session refused: the link does not start with Distill\'s origin.');

            return ['url' => null, 'error' => self::GENERAL_ERROR];
        }

        Transaction::run($this->db, function () use ($session, $helperId, $returnUrl, $requestIds): void {
            $this->sessions->create($session['sessionId'], $helperId, $returnUrl, $session['linkExpiresAt'], $session['sessionMinutes'], $requestIds);
            $this->checks->clear($requestIds);
        });

        return ['url' => $session['url'], 'error' => null];
    }

    /**
     * The return page: /deliveries/{id}?sessionId=…&result=…. Ignored (null) unless the result is known
     * and the session is ours, the logged-in helper's, and covers this request.
     * "sent" is never trusted on its own: unless the receipt is already here, OndeVai looks it up (4.2).
     *
     * @return array{0: string, 1: string}|null flash type and message
     */
    public function handleReturn(int $helperId, int $requestId, string $requestStatus, string $requesterFirstName, string $sessionId, string $result): ?array
    {
        if (!in_array($result, self::RESULTS, true)) {
            return null;
        }
        $session = $this->sessions->find($sessionId);
        if ($session === null || (int) $session['helper_id'] !== $helperId || !$this->sessions->covers((int) $session['id'], $requestId)) {
            return null;
        }
        $this->sessions->setLastResult((int) $session['id'], $result);

        return match ($result) {
            'sent' => $this->afterSent($requestId, $requestStatus, $requesterFirstName),
            'expired' => ['notice', 'Your 10 minutes ran out. Nothing was saved.'],
            'cancelled' => ['notice', 'You left Distill before sending. Nothing was sent.'],
            'not_accepted' => ['error', $this->notAcceptedMessage($requestId, $requesterFirstName)],
        };
    }

    /** @return array{0: string, 1: string} */
    private function afterSent(int $requestId, string $requestStatus, string $requesterFirstName): array
    {
        if ($requestStatus === RequestStatus::ACCEPTED) {
            $result = $this->lookups->lookupQuietly($requestId, ReceiptLookupService::PAGE_LOAD_TIMEOUT);
            if ($result['outcome'] === ReceiptLookupService::MATCHED || $result['outcome'] === ReceiptLookupService::REFUSED) {
                return ReceiptLookupService::message($result, true, $requesterFirstName);
            }

            return ['notice', 'Waiting for the receipt from Distill. Use Check again in a moment.'];
        }

        return $this->lookups->hasMatch($requestId)
            ? ['success', 'Receipt received. Distill checked the amount.']
            : ['notice', 'This request is no longer waiting for a receipt.'];
    }

    private function notAcceptedMessage(int $requestId, string $requesterFirstName): string
    {
        $panel = $this->lookups->panel($requestId, RequestStatus::ACCEPTED, $requesterFirstName);

        // the reason and what to do are in the Receipt card on the same page, so they are not repeated here
        return 'OndeVai did not accept the receipt.' . ($panel['refusal'] !== null ? ' See why in the Receipt card below.' : '');
    }
}
