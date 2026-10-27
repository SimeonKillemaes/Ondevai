<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Services\HelpService;

/** My tasks: the requests a helper accepted. Only the accepted helper can open a task. */
final class TaskController extends Controller
{
    public function __construct(private readonly HelpService $help)
    {
    }

    /** GET /tasks */
    public function index(): void
    {
        $userId = Auth::requireLogin();

        $this->render('tasks/index', ['title' => 'My tasks'] + $this->help->tasks($userId));
    }

    /** GET /tasks/{id} */
    public function show(string $id): void
    {
        $userId = Auth::requireLogin();

        $this->renderTask($userId, (int) $id, []);
    }

    /** POST /tasks/{id}/checklist */
    public function checklist(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $task = $this->findTask($userId, (int) $id);

        // One radio group per item, named outcome[0], outcome[1]…; a group with nothing chosen is missing
        $chosen = Request::postMap('outcome');
        $submitted = [];
        foreach (array_keys($task['items']) as $index) {
            $submitted[] = $chosen[$index] ?? '';
        }

        $errors = $this->help->saveChecklist($userId, (int) $id, $submitted);
        if ($errors !== []) {
            $this->renderTask($userId, (int) $id, $errors, 422);
            return;
        }

        Session::flash('success', 'Checklist saved.');
        Response::redirect('/tasks/' . (int) $id);
    }

    /** POST /tasks/{id}/amount – without a card (US-13) */
    public function amount(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $this->findTask($userId, (int) $id);

        $errors = $this->help->enterAmountWithoutCard($userId, (int) $id, Request::post('amount'));
        if ($errors !== []) {
            $this->renderTask($userId, (int) $id, $errors, 422, ['amount' => Request::post('amount')]);
            return;
        }

        Session::flash('success', 'Amount saved. It is not verified, so this delivery earns no points.');
        Response::redirect('/tasks/' . (int) $id);
    }

    /** POST /tasks/{id}/delivered */
    public function delivered(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();
        $this->findTask($userId, (int) $id);

        if ($this->help->markDelivered($userId, (int) $id)) {
            Session::flash('success', 'Marked as delivered. Thank you for helping!');
        } else {
            Session::flash('error', 'This request can only be marked delivered after it has been paid.');
        }
        Response::redirect('/tasks/' . (int) $id);
    }

    /** @return array<string, mixed> */
    private function findTask(int $userId, int $requestId): array
    {
        $task = $this->help->task($userId, $requestId);
        if ($task === null) {
            throw new HttpException(404, 'This task does not exist.');
        }

        return $task;
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function renderTask(int $userId, int $requestId, array $errors, int $status = 200, array $old = []): void
    {
        $task = $this->findTask($userId, $requestId);

        $this->render('tasks/show', [
            'title' => 'Task ' . $task['request_code'],
            'task' => $task,
            'errors' => $errors,
            'old' => $old,
        ], $status);
    }
}
