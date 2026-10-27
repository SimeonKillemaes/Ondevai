<?php

declare(strict_types=1);

namespace OndeVai\Core;

use PDO;
use Throwable;

/**
 * Runs several database changes as one unit: either all of them are saved,
 * or (when anything fails) none of them.
 */
final class Transaction
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function run(PDO $db, callable $work): mixed
    {
        // Already inside a transaction (e.g. in the integration tests): use a savepoint,
        // so a failure undoes only this unit of work.
        if ($db->inTransaction()) {
            $db->exec('SAVEPOINT ondevai_unit');
            try {
                $result = $work();
                $db->exec('RELEASE SAVEPOINT ondevai_unit');
                return $result;
            } catch (Throwable $exception) {
                $db->exec('ROLLBACK TO SAVEPOINT ondevai_unit');
                throw $exception;
            }
        }

        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }
}
