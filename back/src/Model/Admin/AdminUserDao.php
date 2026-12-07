<?php
declare(strict_types=1);

namespace App\Model\Admin;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;
use App\Model\User\Role;

/** Comptes vus du back-office, en lecture seule (les ecritures passent par UserDao) : tous les utilisateurs, suspendus compris. */
final class AdminUserDao extends Dao
{
    protected const TABLE = 'users';

    protected const COLUMNS = ['users.id', 'users.first_name', 'users.last_name', 'users.email', 'users.role', 'users.banned', 'users.created_at'];

    protected const CASTS = ['id' => 'string', 'banned' => 'bool', 'created_at' => 'datetime'];

    public const SORT_MAP = [
        'lastName'  => 'users.last_name',
        'email'     => 'users.email',
        'createdAt' => 'users.created_at',
    ];

    /** @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function findManyForAdmin(AdminUserFindQuery $params): array
    {
        $query = $this->withSchool();
        if ($params->q !== null) {
            $like = self::containsPattern($params->q);
            $query->whereRaw(
                "users.first_name LIKE ? ESCAPE '!' OR users.last_name LIKE ? ESCAPE '!' OR users.email LIKE ? ESCAPE '!'",
                [$like, $like, $like],
            );
        }
        if ($params->role !== null) {
            $query->where('users.role', $params->role);
        }
        if ($params->schoolId !== null) {
            $query->where('users.school_id', $params->schoolId);
        }

        return $this->paginate($query, $params->page, self::SORT_MAP);
    }

    public function findForAdmin(string $id): ?array
    {
        return $this->withSchool()->where('users.id', $id)->first();
    }

    /** Compteurs du tableau de bord, en une requete. @return array<string, mixed> */
    public function counts(): array
    {
        $participant = Role::Participant->value;
        $creator = Role::Creator->value;
        $admin = Role::Admin->value;

        return $this->table()
            ->selectRaw("SUM(role = ?) AS participant", [$participant])
            ->selectRaw("SUM(role = ?) AS creator", [$creator])
            ->selectRaw("SUM(role = ?) AS admin", [$admin])
            ->selectRaw('(SELECT COUNT(*) FROM events) AS events')
            ->selectRaw("(SELECT COUNT(*) FROM reports WHERE status IN ('open', 'in_review')) AS pending_reports")
            ->first() ?? [];
    }

    private function withSchool(): QueryBuilder
    {
        return $this->query()
            ->selectRaw('COALESCE(s.short_name, s.name) AS school_name')
            ->leftJoin('schools AS s', 's.id', '=', 'users.school_id');
    }
}
