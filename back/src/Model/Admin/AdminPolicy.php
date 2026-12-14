<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Model\User\CreatorStatus;
use App\Model\User\Role;
use App\Model\User\UserService;

final class AdminPolicy
{
    public function __construct(private readonly UserService $users)
    {
    }

    public function assertAdmin(string $actorId): void
    {
        if (!$this->users->isAdmin($actorId)) {
            throw AdminException::adminRequired();
        }
    }

    public function assertCanManage(string $targetId, string $actorId): void
    {
        $this->assertAdmin($actorId);
        if ($targetId === $actorId) {
            throw AdminException::ownAccount();
        }
    }

    public function assertAnAdminRemains(): void
    {
        if ($this->users->countActiveAdmins() === 0) {
            throw AdminException::lastAdmin();
        }
    }

    /** @return array<string, mixed> */
    public function computeChanges(AdminUserDto $before, AdminUserUpdateDto $dto): array
    {
        $changes = array_filter(
            ['role' => $dto->role, 'banned' => $dto->suspended],
            static fn (mixed $v): bool => $v !== null
        );

        if ($dto->role !== null && $dto->role !== $before->role) {
            $changes['creator_status'] = $this->creatorStatusForRole($dto->role)->value;
        }

        return $changes;
    }

    private function creatorStatusForRole(string $role): CreatorStatus
    {
        return $role === Role::Creator->value
            ? CreatorStatus::Approved
            : CreatorStatus::None;
    }
}
