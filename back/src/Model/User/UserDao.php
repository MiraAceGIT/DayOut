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

    /** Colonnes du compte que la connexion et la session relisent (voir account()). */
    public const ACCOUNT_COLUMNS = ['public_id', 'first_name', 'role', 'creator_status', 'banned', 'email_verified'];

    /** @return array{id: int, password_hash: string, public_id: string, first_name: string, role: string, creator_status: string, banned: bool, email_verified: bool}|null */
    public function findForLogin(string $email): ?array
    {
        $row = $this->table()->select('id', 'password_hash', ...self::ACCOUNT_COLUMNS)->where('email', $email)->first();
        return $row === null ? null : ['id' => (int) $row['id'], 'password_hash' => (string) $row['password_hash']] + self::account($row);
    }

    /**
     * Ligne -> compte type, partage avec la session (SessionDao::findActive).
     *
     * @param array<string, mixed> $row
     * @return array{public_id: string, first_name: string, role: string, creator_status: string, banned: bool, email_verified: bool}
     */
    public static function account(array $row): array
    {
        return [
            'public_id'      => (string) $row['public_id'],
            'first_name'     => (string) $row['first_name'],
            'role'           => (string) $row['role'],
            'creator_status' => (string) $row['creator_status'],
            'banned'         => (bool) $row['banned'],
            'email_verified' => (bool) $row['email_verified'],
        ];
    }

    /** Connexion reussie : date, et hash remplace s'il etait d'un ancien cout bcrypt. */
    public function recordLogin(int $id, DateTimeImmutable $at, ?string $newPasswordHash): void
    {
        $this->table()->where('id', $id)->update(
            ['last_login_at' => $at] + ($newPasswordHash === null ? [] : ['password_hash' => $newPasswordHash])
        );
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
