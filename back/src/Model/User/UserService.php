<?php
declare(strict_types=1);

namespace App\Model\User;

final class UserService
{
    public function __construct(private readonly UserDao $users)
    {
    }

    public function isAdmin(string $userId): bool
    {
        return $this->users->isAdmin($userId);
    }

    public function canPublish(string $userId): bool
    {
        return $this->users->canPublish($userId);
    }

    public function schoolIdOf(string $userId): ?string
    {
        return $this->users->schoolIdOf($userId);
    }

    public function findContact(string $userId): ?array
    {
        return $this->users->findContact($userId);
    }

    /** @return array{first_name: string, last_name: string, school: ?string}|null */
    public function findIdentity(string $userId): ?array
    {
        return $this->users->findIdentity($userId);
    }
}
