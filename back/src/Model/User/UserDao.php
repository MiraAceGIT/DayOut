<?php
declare(strict_types=1);

namespace App\Model\User;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;
use DateTimeImmutable;

final class UserDao extends Dao
{
    protected const TABLE = 'users';

    protected const COLUMNS = ['id'];

    protected const FILLABLE = ['email', 'first_name', 'last_name', 'school_id', 'search_radius_km'];

    /** @return array{id: string, email_verified: bool}|null */
    public function findByEmail(string $email): ?array
    {
        $row = $this->table()->select('id', 'email_verified')->where('email', $email)->first();
        return $row === null ? null : ['id' => (string) $row['id'], 'email_verified' => (bool) $row['email_verified']];
    }

    public function findContact(string $id): ?array
    {
        $row = $this->table()->select('email', 'first_name')->where('id', $id)->first();
        return $row === null ? null : ['email' => (string) $row['email'], 'first_name' => (string) $row['first_name']];
    }

    /** @return array{first_name: string, last_name: string, school: ?string}|null ecole : nom court, sinon nom complet */
    public function findIdentity(string $id): ?array
    {
        $row = $this->table()
            ->select('users.first_name', 'users.last_name')
            ->selectRaw('COALESCE(schools.short_name, schools.name) AS school')
            ->leftJoin('schools', 'schools.id', '=', 'users.school_id')
            ->where('users.id', $id)
            ->first();
        return $row === null ? null : [
            'first_name' => (string) $row['first_name'],
            'last_name'  => (string) $row['last_name'],
            'school'     => $row['school'] === null ? null : (string) $row['school'],
        ];
    }

    public function markEmailVerified(string $id, DateTimeImmutable $at): void
    {
        $this->table()->where('id', $id)->update(['email_verified' => true, 'email_verified_at' => $at]);
    }

    public const ACCOUNT_COLUMNS = ['id', 'first_name', 'role', 'creator_status', 'banned', 'email_verified'];

    /**
     * @return array{id: string, password_hash: string, first_name: string, role: string, creator_status: string,
     *               banned: bool, email_verified: bool, school_id: ?string, school_short_name: ?string, school_latitude: ?float, school_longitude: ?float}|null
     */
    public function findForLogin(string $email): ?array
    {
        $accountColumns = array_map(static fn (string $column): string => "users.$column", self::ACCOUNT_COLUMNS);
        $row = $this->table()
            ->select('users.id', 'users.password_hash',
                's.id AS school_id', 's.short_name AS school_short_name', 's.latitude AS school_latitude', 's.longitude AS school_longitude',
                ...$accountColumns)
            ->leftJoin('schools AS s', 's.id', '=', 'users.school_id')
            ->where('users.email', $email)
            ->first();
        if ($row === null) {
            return null;
        }
        return [
            'id' => (string) $row['id'],
            'password_hash' => (string) $row['password_hash'],
            'school_id'         => $row['school_id'] !== null ? (string) $row['school_id'] : null,
            'school_short_name' => $row['school_short_name'],
            'school_latitude'   => $row['school_latitude'] !== null ? (float) $row['school_latitude'] : null,
            'school_longitude'  => $row['school_longitude'] !== null ? (float) $row['school_longitude'] : null,
        ] + self::account($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: string, first_name: string, role: string, creator_status: string, banned: bool, email_verified: bool}
     */
    public static function account(array $row): array
    {
        return [
            'id'             => (string) $row['id'],
            'first_name'     => (string) $row['first_name'],
            'role'           => (string) $row['role'],
            'creator_status' => (string) $row['creator_status'],
            'banned'         => (bool) $row['banned'],
            'email_verified' => (bool) $row['email_verified'],
        ];
    }

    public function recordLogin(string $id, DateTimeImmutable $at, ?string $newPasswordHash): void
    {
        $this->table()->where('id', $id)->update(
            ['last_login_at' => $at] + ($newPasswordHash === null ? [] : ['password_hash' => $newPasswordHash])
        );
    }

    public function schoolIdOf(string $id): ?string
    {
        $schoolId = $this->table()->where('id', $id)->value('school_id');
        return $schoolId === null ? null : (string) $schoolId;
    }

    /** Ecritures du back-office : role, statut createur, suspension. @param array<string, mixed> $fields */
    public function updateAccess(string $id, array $fields): void
    {
        $this->table()->where('id', $id)->update($fields);
    }

    public function countActiveAdmins(): int
    {
        return $this->table()->where('role', Role::Admin->value)->where('banned', false)->count();
    }

    public function isAdmin(string $id): bool
    {
        return $this->active($id)->where('role', Role::Admin->value)->exists();
    }

    public function canPublish(string $id): bool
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

    private function active(string $id): QueryBuilder
    {
        return $this->table()->where('id', $id)->where('banned', false);
    }
}
