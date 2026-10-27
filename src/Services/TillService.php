<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Transaction;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use PDO;

/**
 * The simulated Continente till (US-12). In real life this would be Continente's own system;
 * the rest of the app treats its result exactly like a real till confirmation.
 */
final class TillService
{
    public function __construct(
        private readonly PDO $db,
        private readonly RequestRepository $requests,
        private readonly AssignmentRepository $assignments,
        private readonly TillTransactionRepository $tillTransactions,
        private readonly StoreRepository $stores,
        private readonly TillValidator $validator = new TillValidator(),
    ) {
    }

    /**
     * @param array{store: string, code: string, card_number: string, amount: string} $input
     * @return array{errors: array<string, string>, transactionId: ?int, requestId: ?int}
     */
    public function pay(array $input): array
    {
        $input['code'] = TillValidator::normaliseCode($input['code']);
        $request = $input['code'] === '' ? null : $this->requests->findForTill($input['code']);

        $result = $this->validator->validate($input, $request, $this->stores->ids());
        if ($result['errors'] !== []) {
            return ['errors' => $result['errors'], 'transactionId' => null, 'requestId' => null];
        }

        $requestId = (int) $request['id'];
        // One unit: payment row, verified amount and status "bought" are saved together or not at all
        $transactionId = Transaction::run($this->db, function () use ($requestId, $input, $result): ?int {
            if (!$this->requests->markBought($requestId)) {
                return null; // paid at the same moment by another till or by the manual amount
            }
            $id = $this->tillTransactions->create($requestId, (int) $input['store'], $result['card_number'], $result['amount']);
            $this->assignments->setAmount($requestId, $result['amount'], true);

            return $id;
        });

        if ($transactionId === null) {
            return ['errors' => ['code' => 'This request has already been paid.'], 'transactionId' => null, 'requestId' => null];
        }

        return ['errors' => [], 'transactionId' => $transactionId, 'requestId' => $requestId];
    }

    public function receipt(int $transactionId): ?array
    {
        return $this->tillTransactions->findWithStore($transactionId);
    }
}
