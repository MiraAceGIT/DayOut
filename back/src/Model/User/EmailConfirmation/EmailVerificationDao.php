<?php
declare(strict_types=1);

namespace App\Model\User\EmailConfirmation;

use App\Model\Common\Dao;
use App\Shared\Uuid7;
use DateTimeImmutable;

final class EmailVerificationDao extends Dao
{
    protected const TABLE = 'email_verifications';

    public function createFor(string $userId, string $tokenHash, DateTimeImmutable $expiresAt): void
    {
        $this->table()->insert(['id' => Uuid7::generate(), 'user_id' => $userId, 'token_hash' => $tokenHash, 'expires_at' => $expiresAt]);
    }

    /** @return array{id: string, user_id: string, expires_at: string, used_at: ?string, creator_status: string}|null */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $row = $this->table()
            ->select('email_verifications.id', 'email_verifications.user_id', 'email_verifications.expires_at',
                'email_verifications.used_at', 'u.creator_status')
            ->join('users AS u', 'u.id', '=', 'email_verifications.user_id')
            ->where('email_verifications.token_hash', $tokenHash)
            ->first();
        if ($row === null) {
            return null;
        }
        return [
            'id'             => (string) $row['id'],
            'user_id'        => (string) $row['user_id'],
            'expires_at'     => (string) $row['expires_at'],
            'used_at'        => $row['used_at'] === null ? null : (string) $row['used_at'],
            'creator_status' => (string) $row['creator_status'],
        ];
    }

    public function hasUsableFor(string $userId, DateTimeImmutable $now): bool
    {
        return $this->table()->where('user_id', $userId)->whereNull('used_at')->where('expires_at', '>', $now)->exists();
    }

    public function deleteExpiredBefore(DateTimeImmutable $before): int
    {
        return $this->table()->where('expires_at', '<', $before)->delete();
    }

    /** Renvoi du lien : seul le dernier lien envoye marche. */
    public function deleteUnusedFor(string $userId): void
    {
        $this->table()->where('user_id', $userId)->whereNull('used_at')->delete();
    }

    public function markUsed(string $id, DateTimeImmutable $at): int
    {
        return $this->table()->where('id', $id)->whereNull('used_at')->update(['used_at' => $at]);
    }
}
