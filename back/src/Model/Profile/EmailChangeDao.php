<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Model\Common\Dao;
use DateTimeImmutable;

final class EmailChangeDao extends Dao
{
    protected const TABLE = 'email_changes';

    protected const PRIMARY_KEY = 'user_id';

    public function replaceFor(string $userId, string $newEmail, string $tokenHash, DateTimeImmutable $expiresAt): void
    {
        $this->table()->where('user_id', $userId)->delete();
        $this->table()->insert(['user_id' => $userId, 'new_email' => $newEmail, 'token_hash' => $tokenHash, 'expires_at' => $expiresAt]);
    }

    /** @return array{user_id: string, new_email: string, expires_at: string}|null */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $row = $this->table()->select('user_id', 'new_email', 'expires_at')->where('token_hash', $tokenHash)->first();
        if ($row === null) {
            return null;
        }
        return ['user_id' => (string) $row['user_id'], 'new_email' => (string) $row['new_email'], 'expires_at' => (string) $row['expires_at']];
    }

    public function pendingEmailOf(string $userId, DateTimeImmutable $now): ?string
    {
        $email = $this->table()->where('user_id', $userId)->where('expires_at', '>', $now)->value('new_email');
        return $email === null ? null : (string) $email;
    }

    public function deleteFor(string $userId): void
    {
        $this->table()->where('user_id', $userId)->delete();
    }
}
