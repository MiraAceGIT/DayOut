<?php
declare(strict_types=1);

namespace App\Model\User;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;
use App\Model\Creator\CreatorStatus;
use DateTimeImmutable;

final class UserDao extends Dao
{
    protected const TABLE = 'users';

    protected const COLUMNS = ['id'];

    protected const FILLABLE = ['email', 'first_name', 'last_name', 'school_id', 'search_radius_km'];

    /** @return array{id: int, email_verified: bool}|null */
    public function findByEmail(string $email): ?array
    {
        $row = $this->table()->select('id', 'email_verified')->where('email', $email)->first();
        return $row === null ? null : ['id' => (int) $row['id'], 'email_verified' => (bool) $row['email_verified']];
    }

    public function markEmailVerified(int $id, DateTimeImmutable $at): void
    {
        $this->table()->where('id', $id)->update(['email_verified' => true, 'email_verified_at' => $at]);
    }

    public function isAdmin(int $id): bool
    {
        return $this->active($id)->where('role', Role::Admin->value)->exists();
    }

    public function canPublish(int $id): bool
    {
        return $this->active($id)
            ->where('email_verified', true)
            ->where(static function (QueryBuilder $q): void {
                $q->where('role', Role::Admin->value)
                    ->orWhere(static function (QueryBuilder $creator): void {
                        $creator->where('role', Role::Creator->value)->where('creator_status', CreatorStatus::Approved->value);
                    });
            })
            ->exists();
    }

    private function active(int $id): QueryBuilder
    {
        return $this->table()->where('id', $id)->where('banned', false);
    }
}
