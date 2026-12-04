<?php
declare(strict_types=1);

namespace App\Model\Session;

use App\Model\Common\Dao;
use App\Model\User\UserDao;
use DateTimeImmutable;

/** Table `user_sessions` : seul le SHA-256 du jeton du cookie est stocke. */
final class SessionDao extends Dao
{
    protected const TABLE = 'user_sessions';

    public function createFor(int $userId, string $tokenHash, string $csrfToken, DateTimeImmutable $expiresAt): int
    {
        return $this->table()->insert([
            'user_id' => $userId, 'token_hash' => $tokenHash, 'csrf_token' => $csrfToken, 'expires_at' => $expiresAt,
        ]);
    }

    /**
     * Session non expiree et son compte en une requete : le compte est relu a chaque appel, une suspension ou un
     * changement de role vaut des la requete suivante.
     *
     * @return array{user_id: int, csrf_token: string, expires_at: string, public_id: string, first_name: string,
     *               role: string, creator_status: string, banned: bool, email_verified: bool}|null
     */
    public function findActive(string $tokenHash, DateTimeImmutable $now): ?array
    {
        $row = $this->table()
            ->select('user_sessions.user_id', 'user_sessions.csrf_token', 'user_sessions.expires_at',
                ...array_map(static fn (string $column): string => "u.$column", UserDao::ACCOUNT_COLUMNS))
            ->join('users AS u', 'u.id', '=', 'user_sessions.user_id')
            ->where('user_sessions.token_hash', $tokenHash)
            ->where('user_sessions.expires_at', '>', $now)
            ->first();
        if ($row === null) {
            return null;
        }
        return [
            'user_id'    => (int) $row['user_id'],
            'csrf_token' => (string) $row['csrf_token'],
            'expires_at' => (string) $row['expires_at'],
        ] + UserDao::account($row);
    }

    public function deleteByTokenHash(string $tokenHash): void
    {
        $this->table()->where('token_hash', $tokenHash)->delete();
    }

    public function deleteExpiredBefore(DateTimeImmutable $before): int
    {
        return $this->table()->where('expires_at', '<', $before)->delete();
    }
}
