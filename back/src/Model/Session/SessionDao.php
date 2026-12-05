<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Model\Common\Dao;
use App\Model\User\UserDao;
use App\Shared\Uuid7;
use DateTimeImmutable;

/** Table `user_sessions` : seul le SHA-256 du jeton du cookie est stocke. */
final class SessionDao extends Dao
{
    protected const TABLE = 'user_sessions';

    public function createFor(string $userId, string $tokenHash, string $csrfToken, DateTimeImmutable $now, DateTimeImmutable $expiresAt): void
    {
        $this->table()->insert([
            'id' => Uuid7::generate(), 'user_id' => $userId, 'token_hash' => $tokenHash, 'csrf_token' => $csrfToken,
            'expires_at' => $expiresAt, 'last_seen_at' => $now,
        ]);
    }

    /**
     * Session ni expiree ni inactive, et son compte, en une requete : le compte est relu a chaque appel, une
     * suspension ou un changement de role vaut des la requete suivante.
     *
     * @return array{user_id: string, csrf_token: string, expires_at: string, last_seen_at: string, id: string, first_name: string,
     *               role: string, creator_status: string, banned: bool, email_verified: bool,
     *               school_id: ?string, school_short_name: ?string, school_latitude: ?float, school_longitude: ?float}|null
     */
    public function findActive(string $tokenHash, DateTimeImmutable $now, DateTimeImmutable $seenAfter): ?array
    {
        $userColumns = array_map(static fn (string $column): string => "u.$column", UserDao::ACCOUNT_COLUMNS);
        $row = $this->table()
            ->select('user_sessions.user_id', 'user_sessions.csrf_token', 'user_sessions.expires_at', 'user_sessions.last_seen_at',
                's.id AS school_id', 's.short_name AS school_short_name', 's.latitude AS school_latitude', 's.longitude AS school_longitude',
                ...$userColumns)
            ->join('users AS u', 'u.id', '=', 'user_sessions.user_id')
            ->leftJoin('schools AS s', 's.id', '=', 'u.school_id')
            ->where('user_sessions.token_hash', $tokenHash)
            ->where('user_sessions.expires_at', '>', $now)
            ->where('user_sessions.last_seen_at', '>', $seenAfter)
            ->first();
        if ($row === null) {
            return null;
        }
        return [
            'user_id'      => (string) $row['user_id'],
            'csrf_token'   => (string) $row['csrf_token'],
            'expires_at'   => (string) $row['expires_at'],
            'last_seen_at' => (string) $row['last_seen_at'],
            'school_id'         => $row['school_id'] !== null ? (string) $row['school_id'] : null,
            'school_short_name' => $row['school_short_name'],
            'school_latitude'   => $row['school_latitude'] !== null ? (float) $row['school_latitude'] : null,
            'school_longitude'  => $row['school_longitude'] !== null ? (float) $row['school_longitude'] : null,
        ] + UserDao::account($row);
    }

    public function touch(string $tokenHash, DateTimeImmutable $now): void
    {
        $this->table()->where('token_hash', $tokenHash)->update(['last_seen_at' => $now]);
    }

    public function deleteByTokenHash(string $tokenHash): void
    {
        $this->table()->where('token_hash', $tokenHash)->delete();
    }

    public function deleteAllOf(string $userId): int
    {
        return $this->table()->where('user_id', $userId)->delete();
    }

    public function deleteEnded(DateTimeImmutable $now, DateTimeImmutable $seenBefore): int
    {
        return $this->table()->where('expires_at', '<=', $now)->orWhere('last_seen_at', '<=', $seenBefore)->delete();
    }
}
