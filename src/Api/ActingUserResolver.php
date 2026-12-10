<?php

declare(strict_types=1);

namespace OndeVai\Api;

use OndeVai\Repositories\ConnectionRepository;
use OndeVai\Repositories\UserRepository;

/** Turns the X-Acting-User header into an ActingUser (emails are stored in lower case). */
final class ActingUserResolver
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly ConnectionRepository $connections,
    ) {
    }

    public function resolve(?string $header): ActingUser
    {
        $given = self::normalise($header);
        if ($given === null) {
            return ActingUser::none();
        }

        $user = $this->users->findByEmail($given);
        if ($user === null) {
            return new ActingUser($given);
        }

        $userId = (int) $user['id'];

        return new ActingUser($given, $userId, (string) $user['email'], $this->connections->existsForUser($userId));
    }

    /** " Ines@Example.com " → "ines@example.com"; an empty header counts as missing. */
    public static function normalise(?string $header): ?string
    {
        if ($header === null) {
            return null;
        }
        $email = mb_strtolower(trim($header));

        return $email === '' ? null : $email;
    }
}
