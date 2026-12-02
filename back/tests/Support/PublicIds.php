<?php
declare(strict_types=1);

namespace Tests\Support;

use PDO;

/**
 * Identifiants publics (users.public_id, UUID v7) des bases SQLite des tests unitaires : deterministes, derives de l'id
 * interne, pour que les assertions les connaissent. Format valide (version 7, variante RFC 4122).
 */
final class PublicIds
{
    public static function of(int $userId): string
    {
        return sprintf('00000000-0000-7000-8000-%012d', $userId);
    }

    /** Ajoute la colonne a une table `users` SQLite deja remplie et donne a chaque ligne son identifiant public. */
    public static function addTo(PDO $pdo, string $table = 'users'): void
    {
        $pdo->exec("ALTER TABLE $table ADD COLUMN public_id TEXT");
        $pdo->exec("UPDATE $table SET public_id = printf('00000000-0000-7000-8000-%012d', id)");
        $pdo->exec("CREATE UNIQUE INDEX uk_{$table}_public_id ON $table (public_id)");
    }
}
