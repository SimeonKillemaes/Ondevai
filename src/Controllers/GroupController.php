<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Auth;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Core\Session;
use OndeVai\Services\GroupRules;
use OndeVai\Services\GroupService;

/**
 * Groups (flow 5). Every action needs a logged-in user; a group's page is only for its members
 * (everyone else gets "not found", so nobody can find out which groups exist).
 */
final class GroupController extends Controller
{
    private const INVALID_INVITE = 'This invite link is not valid. Ask the person who sent it for a new link.';

    public function __construct(private readonly GroupService $groups)
    {
    }

    /** GET /groups – My groups */
    public function index(): void
    {
        $userId = Auth::requireLogin();

        $this->render('groups/index', ['title' => 'My groups', 'groups' => $this->groups->myGroups($userId)]);
    }

    /** GET /groups/new */
    public function create(): void
    {
        Auth::requireLogin();

        $this->renderForm(['name' => '', 'type' => GroupRules::TYPE_PRIVATE], []);
    }

    /** POST /groups */
    public function store(): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $input = Request::only(['name', 'type']);
        $result = $this->groups->create($userId, $input);
        if ($result['errors'] !== []) {
            $this->renderForm($input, $result['errors'], 422);
            return;
        }

        Session::flash('success', $input['type'] === GroupRules::TYPE_PRIVATE
            ? 'Your group has been created. Share the invite link below with your neighbours.'
            : 'Your group has been created. Neighbours can now find it by its name.');
        Response::redirect('/groups/' . $result['groupId']);
    }

    /** GET /groups/{id} */
    public function show(string $id): void
    {
        $userId = Auth::requireLogin();

        $page = $this->groups->page($userId, (int) $id);
        if ($page === null) {
            throw new HttpException(404, 'This group does not exist or you are not a member.');
        }

        $group = $page['group'];
        $showInvite = $group['type'] === GroupRules::TYPE_PRIVATE && $group['role'] === GroupRules::ROLE_ADMIN;
        $this->render('groups/show', [
            'title' => $group['name'],
            'userId' => $userId,
            'inviteUrl' => $showInvite ? Request::baseUrl() . '/join/' . $group['invite_code'] : null,
        ] + $page);
    }

    /** GET /groups/search?q= – find public groups (US-23) */
    public function search(): void
    {
        $userId = Auth::requireLogin();

        $query = mb_substr(Request::query('q'), 0, GroupRules::NAME_MAX);
        $this->render('groups/search', [
            'title' => 'Find public groups',
            'query' => $query,
            'results' => $this->groups->searchPublic($userId, $query),
        ]);
    }

    /** POST /groups/{id}/join – join a public group with one click (US-23) */
    public function joinPublic(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $outcome = $this->groups->joinPublic($userId, (int) $id);
        if ($outcome === GroupService::NOT_FOUND) {
            throw new HttpException(404, 'This group does not exist or cannot be joined without an invite link.');
        }

        $this->flashJoined($outcome);
        Response::redirect('/groups/' . (int) $id);
    }

    /** GET /join/{code} – the invite link (US-19) */
    public function showJoin(string $code): void
    {
        $group = $this->groups->findByInviteCode($code);
        if ($group === null) {
            throw new HttpException(404, self::INVALID_INVITE);
        }

        if (!Auth::check()) {
            // log in or register first, then come back here
            Auth::rememberReturnPath('/join/' . $code);
            Session::flash('notice', 'Log in or create an account to join "' . $group['name'] . '".');
            Response::redirect('/login');
        }

        $userId = (int) Auth::userId();
        $this->render('groups/join', [
            'title' => 'Join ' . $group['name'],
            'group' => $group,
            'code' => $code,
            'isMember' => $this->groups->page($userId, (int) $group['id']) !== null,
        ]);
    }

    /** POST /join/{code} */
    public function join(string $code): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $result = $this->groups->joinByInviteCode($userId, $code);
        if ($result['outcome'] === GroupService::NOT_FOUND) {
            throw new HttpException(404, self::INVALID_INVITE);
        }

        $this->flashJoined($result['outcome']);
        Response::redirect('/groups/' . $result['groupId']);
    }

    /** GET /groups/{id}/leave – asks for confirmation and shows what will happen (US-27) */
    public function confirmLeave(string $id): void
    {
        $userId = Auth::requireLogin();

        $preview = $this->groups->leavePreview($userId, (int) $id);
        if ($preview === null) {
            throw new HttpException(404, 'This group does not exist or you are not a member.');
        }

        $this->render('groups/leave', ['title' => 'Leave ' . $preview['group']['name']] + $preview);
    }

    /** POST /groups/{id}/leave */
    public function leave(string $id): void
    {
        $userId = Auth::requireLogin();
        $this->verifyCsrf();

        $result = $this->groups->leave($userId, (int) $id);
        if ($result['outcome'] === GroupService::NOT_MEMBER) {
            throw new HttpException(404, 'This group does not exist or you are not a member.');
        }

        $message = $result['outcome'] === GroupService::GROUP_DELETED
            ? 'You left the group. You were the last member, so the group has been deleted.'
            : 'You left the group.';
        if ($result['cancelled'] > 0) {
            $message .= $result['cancelled'] === 1
                ? ' 1 request that was only shared with this group has been cancelled.'
                : ' ' . $result['cancelled'] . ' requests that were only shared with this group have been cancelled.';
        }
        Session::flash('success', $message);
        Response::redirect('/groups');
    }

    private function flashJoined(string $outcome): void
    {
        if ($outcome === GroupService::JOINED) {
            Session::flash('success', 'Welcome! You are now a member of this group.');
        } else {
            Session::flash('notice', 'You are already a member of this group.');
        }
    }

    /**
     * @param array{name: string, type: string} $input
     * @param array<string, string> $errors
     */
    private function renderForm(array $input, array $errors, int $status = 200): void
    {
        $this->render('groups/form', ['title' => 'Create a group', 'input' => $input, 'errors' => $errors], $status);
    }
}
