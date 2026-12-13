<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Model\Common\Dao;
use App\Model\User\CreatorStatus;
use DateTimeImmutable;

final class ProfileDao extends Dao
{
    protected const TABLE = 'users';

    protected const FILLABLE = ['first_name', 'last_name', 'search_radius_km'];

    /** @return array<string, mixed>|null */
    public function findFor(string $userId): ?array
    {
        return $this->table()
            ->select('users.id', 'users.first_name', 'users.last_name', 'users.email', 'users.avatar_url', 'users.role', 'users.creator_status',
                'users.search_radius_km', 's.id AS school_id', 's.name AS school_name', 's.short_name AS school_short_name')
            ->leftJoin('schools AS s', 's.id', '=', 'users.school_id')
            ->where('users.id', $userId)
            ->first();
    }

    public function passwordHashOf(string $userId): ?string
    {
        $hash = $this->table()->where('id', $userId)->value('password_hash');
        return $hash === null ? null : (string) $hash;
    }

    /** @param array<string, mixed> $fields */
    public function updateFields(string $userId, array $fields): void
    {
        $this->updateById($userId, $fields);
    }

    public function updatePassword(string $userId, string $passwordHash): void
    {
        $this->table()->where('id', $userId)->update(['password_hash' => $passwordHash]);
    }

    public function emailExists(string $email): bool
    {
        return $this->table()->where('email', $email)->exists();
    }

    public function changeEmail(string $userId, string $email, DateTimeImmutable $at): void
    {
        $this->table()->where('id', $userId)->update(['email' => $email, 'email_verified' => true, 'email_verified_at' => $at]);
    }

    public function updateAvatar(string $userId, ?string $avatarUrl): void
    {
        $this->table()->where('id', $userId)->update(['avatar_url' => $avatarUrl]);
    }

    public function markCreatorPending(string $userId): void
    {
        $this->table()->where('id', $userId)->update(['creator_status' => CreatorStatus::Pending->value]);
    }

    public function deleteAccount(string $userId): int
    {
        return $this->deleteById($userId);
    }
}
