<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\Log\Log;
use App\Core\Orm\Connection;
use App\Model\Common\PageDto;
use App\Model\Session\SessionService;
use App\Model\User\UserDao;

final class AdminService
{
    public function __construct(
        private readonly AdminUserDao $adminUsers,
        private readonly UserDao $users,
        private readonly SessionService $sessions,
        private readonly Connection $connection,
        private readonly AdminPolicy $policy,
    ) {
    }

    /** @return array{usersByRole: array{participant: int, creator: int, admin: int}, events: int, pendingReports: int} */
    public function stats(string $actorId): array
    {
        $this->policy->assertAdmin($actorId);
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
        $this->policy->assertAdmin($actorId);
        [$rows, $total] = $this->adminUsers->findManyForAdmin($query);

        return PageDto::of(array_map(AdminUserDto::fromRow(...), $rows), $query->page, $total);
    }

    /**
     * Suspendre ferme aussi toutes les sessions du compte : il est deconnecte tout de suite.
     * Le statut createur suit le role : un compte passe createur ici est valide (sinon canPublish le refuse).
     */
    public function updateUser(string $id, AdminUserUpdateDto $dto, string $actorId): AdminUserDto
    {
        $this->policy->assertCanManage($id, $actorId);
        $before = $this->findUser($id);
        $changes = $this->policy->computeChanges($before, $dto);

        $this->connection->transaction(function () use ($id, $changes, $dto): void {
            $this->users->updateAccess($id, $changes);
            if ($dto->suspended === true) {
                $this->sessions->closeAllOf($id, 'account_suspended');
            }
            $this->policy->assertAnAdminRemains();
        });

        $after = $this->findUser($id);
        Log::audit('admin.user_update', 'user', $id, 'success', [
            'admin_id' => $actorId,
            'before'   => ['role' => $before->role, 'suspended' => $before->suspended],
            'after'    => ['role' => $after->role, 'suspended' => $after->suspended],
        ]);

        return $after;
    }

    /** Un compte encore reference (evenements crees...) est refuse par la base : 409 CONFLICT. */
    public function deleteUser(string $id, string $actorId): void
    {
        $this->policy->assertCanManage($id, $actorId);
        $this->connection->transaction(function () use ($id): void {
            if ($this->users->deleteById($id) === 0) {
                throw AdminException::userNotFound($id);
            }
            $this->policy->assertAnAdminRemains();
        });
        Log::audit('admin.user_delete', 'user', $id, 'success', ['admin_id' => $actorId]);
    }

    private function findUser(string $id): AdminUserDto
    {
        return AdminUserDto::fromRow($this->adminUsers->findForAdmin($id) ?? throw AdminException::userNotFound($id));
    }
}
