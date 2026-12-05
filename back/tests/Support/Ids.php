<?php
declare(strict_types=1);

namespace Tests\Support;

use PDO;

/** UUID deterministes numerotes : les fixtures ecrivent `uuid(3)` en SQL (FixturePdo), les assertions comparent des numeros. */
final class Ids
{
    public static function of(int $number): string
    {
        return sprintf('00000000-0000-7000-8000-%012d', $number);
    }

    /** @param list<int> $numbers */
    public static function csv(array $numbers): string
    {
        return implode(',', array_map(self::of(...), $numbers));
    }

    /** -1 pour un UUID qui ne vient pas de of() (ex. genere par l'application). */
    public static function numberOf(string $id): int
    {
        return preg_match('/^00000000-0000-7000-8000-(\d{12})$/D', $id, $m) === 1 ? (int) $m[1] : -1;
    }

    public static function sqlite(): FixturePdo
    {
        return new FixturePdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
}
