<?php
declare(strict_types=1);

namespace Tests\Support;

use PDO;

/** Deterministes, derives de l'id interne : les assertions les connaissent. */
final class PublicIds
{
    public static function of(int $userId): string
    {
        return sprintf('00000000-0000-7000-8000-%012d', $userId);
    }

    public static function addTo(PDO $pdo, string $table = 'users'): void
    {
        $pdo->exec("ALTER TABLE $table ADD COLUMN public_id TEXT");
        $pdo->exec("UPDATE $table SET public_id = printf('00000000-0000-7000-8000-%012d', id)");
        $pdo->exec("CREATE UNIQUE INDEX uk_{$table}_public_id ON $table (public_id)");
    }
}
