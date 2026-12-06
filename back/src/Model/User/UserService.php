<?php
declare(strict_types=1);

namespace App\Model\User;

/** Ce que les autres features peuvent demander d'un compte, sans toucher a UserDao. */
final class UserService
{
    public function __construct(private readonly UserDao $users)
    {
    }

    public function isAdmin(string $userId): bool
    {
        return $this->users->isAdmin($userId);
    }

    /** Admin, ou createur approuve, adresse confirmee, non banni. */
    public function canPublish(string $userId): bool
    {
        return $this->users->canPublish($userId);
    }
}
