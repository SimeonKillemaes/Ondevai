<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Api\ActingUserResolver;
use OndeVai\Api\ApiException;
use OndeVai\Core\Clock;
use OndeVai\Repositories\GuestSessionRepository;
use OndeVai\Repositories\ReceiptCheckRepository;
use OndeVai\Repositories\ReceiptMatchRepository;

/**
 * Contract 4.2 (US-35): ask Distill for the lines it sent for a request, and the waiting state.
 *
 * A lookup happens only on the return page, when the task or request page of an accepted request is
 * opened, or on "Check again"; and at most once per request every 30 seconds (stored in the database).
 * The caller has already checked that the viewer is the requester or the accepted helper.
 * X-Acting-User is always the accepted helper. A "sent" answer goes through ReceiptMatchService, exactly
 * like a PUT 3.2, so a retry or a lost send is never counted twice.
 */
final class ReceiptLookupService
{
    public const PAGE_LOAD_TIMEOUT = 5;
    public const CHECK_AGAIN_TIMEOUT = 30;

    // What a lookup ended with
    public const NOT_CONFIGURED = 'not_configured';
    public const NOT_ACCEPTED = 'not_accepted';
    public const THROTTLED = 'throttled';
    public const UNAVAILABLE = 'unavailable';
    public const MATCHED = 'matched';
    public const REFUSED = 'refused';

    public function __construct(
        private readonly ?DistillClient $client,                 // null: Distill is not configured
        private readonly ReceiptCheckRepository $checks,
        private readonly GuestSessionRepository $sessions,
        private readonly ReceiptMatchRepository $matches,
        private readonly ReceiptMatchService $receiptMatch,
        private readonly ActingUserResolver $actingUsers,
        private readonly Clock $clock,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->client !== null;
    }

    /**
     * @return array{outcome: string, refusal: ?string} outcome: none | in_progress | expired | matched | refused
     *         | unavailable | throttled | not_accepted | not_configured; refusal: the error code when refused
     */
    public function lookup(int $requestId, int $timeoutSeconds): array
    {
        if ($this->client === null) {
            return self::result(self::NOT_CONFIGURED);
        }
        $request = $this->checks->requestForLookup($requestId);
        if ($request === null || $request['status'] !== RequestStatus::ACCEPTED) {
            return self::result(self::NOT_ACCEPTED);
        }
        if (!$this->checks->claimLookup($requestId)) {
            return self::result(self::THROTTLED);
        }

        $code = trim($request['code']);
        try {
            $answer = $this->client->fetchRequestLines($request['helper_email'], $code, $timeoutSeconds);
        } catch (DistillException) {
            return self::result(self::UNAVAILABLE);              // details are in the API call log
        }

        $this->checks->setLookupStatus($requestId, $answer['status']);
        if ($answer['status'] !== 'sent') {
            return self::result($answer['status']);
        }

        return $this->apply($code, $request['helper_email'], $answer['match'] ?? null);
    }

    /** "Check again" or a page load, after the viewer was checked. Never throws: the page always loads. */
    public function lookupQuietly(int $requestId, int $timeoutSeconds): array
    {
        try {
            return $this->lookup($requestId, $timeoutSeconds);
        } catch (\Throwable $exception) {
            error_log('Receipt lookup failed: ' . $exception::class);

            return self::result(self::UNAVAILABLE);
        }
    }

    /**
     * What the task page and request page show about the receipt.
     *
     * @return array{configured: bool, waiting: bool, expired: bool, refusal: ?string, refusalTodo: ?string, accepted: bool}
     *         refusal: the plain-language reason of the last refusal (only while accepted), refusalTodo: what to do
     */
    public function panel(int $requestId, string $status, string $requesterFirstName): array
    {
        $accepted = $status === RequestStatus::ACCEPTED;
        $state = $this->checks->stateOf($requestId);
        $lookupStatus = $state['lookup_status'] ?? null;
        $waiting = ReceiptCheckState::isWaiting($status, $this->sessions->latestForRequest($requestId), $lookupStatus, $this->clock->now());
        $refusalCode = $accepted ? ($state['refusal_code'] ?? null) : null;

        return [
            'configured' => $this->client !== null,
            'accepted' => $accepted,
            'waiting' => $waiting,
            'expired' => $accepted && !$waiting && $lookupStatus === 'expired',
            'refusal' => $refusalCode === null ? null : ReceiptRefusalText::reason($refusalCode, $requesterFirstName),
            'refusalTodo' => $refusalCode === null ? null : ReceiptRefusalText::whatToDo($refusalCode),
        ];
    }

    /**
     * The message after "Check again" (US-35), for the helper or the requester.
     *
     * @param array{outcome: string, refusal: ?string} $result
     * @return array{0: string, 1: string} flash type and message
     */
    public static function message(array $result, bool $forHelper, string $requesterFirstName): array
    {
        return match ($result['outcome']) {
            'none' => ['notice', 'Distill has nothing for this request yet.'],
            'in_progress' => ['notice', 'The receipt is still being scanned in Distill.'],
            'expired' => ['notice', 'The receipt session ran out. The helper can upload the receipt again.'],
            self::MATCHED => ['success', 'Receipt received. Distill checked the amount.'],
            self::REFUSED => ['error', 'OndeVai did not accept the receipt. ' . ($forHelper
                ? ReceiptRefusalText::reason((string) $result['refusal'], $requesterFirstName) . ' ' . ReceiptRefusalText::whatToDo((string) $result['refusal'])
                : 'Your helper sees why and can upload it again.')],
            self::THROTTLED => ['notice', 'Checked a moment ago. Try again in a few seconds.'],
            self::NOT_ACCEPTED => ['notice', 'This request is no longer waiting for a receipt.'],
            self::NOT_CONFIGURED => ['notice', 'Receipt checks with Distill are not available.'],
            default => ['error', 'Distill is not available right now. Please try again later.'],
        };
    }

    /** A "sent" answer: the match goes through exactly the same checks as a PUT 3.2. */
    private function apply(string $code, string $helperEmail, mixed $match): array
    {
        if (!is_array($match) || ReceiptMatchValidator::error($match) !== null) {
            error_log("Receipt lookup for $code: Distill's match is not in the contract's shape.");

            return self::result(self::UNAVAILABLE);
        }

        try {
            $this->receiptMatch->match($this->actingUsers->resolve($helperEmail), $code, $match);
        } catch (ApiException $refused) {
            return self::result(self::REFUSED, $refused->error->value);   // saved by ReceiptMatchService
        }

        return self::result(self::MATCHED);
    }

    /**
     * The passed receipt check of a request, ready for the view; null when it has none (for example a
     * purchase reported by hand, which looks as before).
     *
     * @return array<string, mixed>|null
     */
    public function overview(int $requestId): ?array
    {
        $match = $this->matches->overviewOf($requestId);
        if ($match === null) {
            return null;
        }

        return ReceiptOverview::build($match, $this->matches->overviewItems($requestId), $this->matches->overviewLines($requestId));
    }

    /** Whether the request has a receipt match from Distill (after a send or a lookup). */
    public function hasMatch(int $requestId): bool
    {
        return $this->matches->matchOf($requestId) !== null;
    }

    /** @return array{outcome: string, refusal: ?string} */
    private static function result(string $outcome, ?string $refusal = null): array
    {
        return ['outcome' => $outcome, 'refusal' => $refusal];
    }
}
