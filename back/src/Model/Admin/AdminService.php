<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\Log\Log;
use App\Model\Common\PageDto;
use App\Model\Session\SessionService;
use App\Model\User\UserDao;

final class AdminService
{
    public function __construct(
        private readonly AdminUserDao $adminUsers,
        private readonly UserDao $users,
        private readonly SessionService $sessions,
    ) {
    }

    /** @return array{usersByRole: array{participant: int, creator: int, admin: int}, events: int, pendingReports: int} */
    public function stats(string $actorId): array
    {
        $this->assertAdmin($actorId);
        $counts = array_map('intval', $this->adminUsers->counts());

        return [
            'usersByRole' => ['participant' => $counts['participant'] ?? 0, 'creator' => $counts['creator'] ?? 0, 'admin' => $counts['admin'] ?? 0],
            'events' => $counts['events'] ?? 0,
            'pendingReports' => $counts['pending_reports'] ?? 0,
        ];
    }

    /** @return PageDto<AdminUserDto> */
    public function findUsers(AdminUserFindQuery $query, string $actorId): PageDto
    {
        $this->assertAdmin($actorId);
        [$rows, $total] = $this->adminUsers->findManyForAdmin($query);

        return PageDto::of(array_map(AdminUserDto::fromRow(...), $rows), $query->page, $total);
    }

    /** Suspendre ferme aussi toutes les sessions du compte : il est deconnecte tout de suite. */
    public function updateUser(string $id, AdminUserUpdateDto $dto, string $actorId): AdminUserDto
    {
        $this->assertCanManage($id, $actorId);
        $this->findUser($id);
        $row = array_filter(['role' => $dto->role, 'banned' => $dto->suspended], static fn (mixed $v): bool => $v !== null);
        $this->adminUsers->updateById($id, $row);
        if ($dto->suspended === true) {
            $this->sessions->closeAllOf($id, 'account_suspended');
        }
        Log::audit('admin.user_update', 'user', $id, 'success', ['admin_id' => $actorId, 'fields' => array_keys($row)]);

        return $this->findUser($id);
    }

    /** Un compte encore reference (evenements crees...) est refuse par la base : 409 CONFLICT. */
    public function deleteUser(string $id, string $actorId): void
    {
        $this->assertCanManage($id, $actorId);
        if ($this->adminUsers->deleteById($id) === 0) {
            throw AdminException::userNotFound($id);
        }
        Log::audit('admin.user_delete', 'user', $id, 'success', ['admin_id' => $actorId]);
    }

    private function assertAdmin(string $actorId): void
    {
        if (!$this->users->isAdmin($actorId)) {
            throw AdminException::adminRequired();
        }
    }

    private function assertCanManage(string $id, string $actorId): void
    {
        $this->assertAdmin($actorId);
        if ($id === $actorId) {
            throw AdminException::ownAccount();
        }
    }

    private function findUser(string $id): AdminUserDto
    {
        return AdminUserDto::fromRow($this->adminUsers->findForAdmin($id) ?? throw AdminException::userNotFound($id));
    }
}
