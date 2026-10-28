<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Mutual rating (US-25). Pure: no database.
 * $request has: status, requester_id, helper_id (null when nobody accepted it).
 */
final class RatingRules
{
    public const COMMENT_MAX = 500;

    public const STAR_LABELS = [
        1 => '1 – poor',
        2 => '2 – could be better',
        3 => '3 – okay',
        4 => '4 – good',
        5 => '5 – excellent',
    ];

    /** The person this rater rates: the other side of the request, or null when they are not part of it. */
    public static function ratedUserId(array $request, int $raterId): ?int
    {
        if ($request['helper_id'] === null) {
            return null;
        }

        return match ($raterId) {
            (int) $request['requester_id'] => (int) $request['helper_id'],
            (int) $request['helper_id'] => (int) $request['requester_id'],
            default => null,
        };
    }

    /**
     * @param array{stars: string, comment: string} $input
     * @return array{errors: array<string, string>, toUserId: ?int, stars: ?int, comment: ?string}
     */
    public function validate(array $request, int $raterId, bool $alreadyRated, array $input): array
    {
        $errors = [];
        $toUserId = self::ratedUserId($request, $raterId);

        if ($toUserId === null) {
            $errors['rating'] = 'Only the requester and the helper of this request can rate.';
        } elseif ($toUserId === $raterId) {
            $errors['rating'] = 'You cannot rate yourself.';
        } elseif ($request['status'] !== RequestStatus::CLOSED) {
            $errors['rating'] = 'You can rate once the request is closed.';
        } elseif ($alreadyRated) {
            $errors['rating'] = 'You have already rated this request.';
        }

        $stars = ctype_digit($input['stars']) ? (int) $input['stars'] : 0;
        if ($stars < 1 || $stars > 5) {
            $errors['stars'] = 'Choose from 1 to 5 stars.';
        }

        $comment = trim($input['comment']);
        if (mb_strlen($comment) > self::COMMENT_MAX) {
            $errors['comment'] = 'Use at most ' . self::COMMENT_MAX . ' characters.';
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'toUserId' => null, 'stars' => null, 'comment' => null];
        }

        return ['errors' => [], 'toUserId' => $toUserId, 'stars' => $stars, 'comment' => $comment === '' ? null : $comment];
    }
}
