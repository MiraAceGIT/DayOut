<?php
declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOStatement;

/** SQLite de test ou `uuid(3)` dans le SQL devient l'UUID Ids::of(3) : les fixtures gardent des numeros lisibles. */
class FixturePdo extends PDO
{
    public function exec(string $statement): int|false
    {
        return parent::exec(self::expand($statement));
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(self::expand($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return parent::query(self::expand($query), $fetchMode, ...$fetchModeArgs);
    }

    private static function expand(string $sql): string
    {
        return (string) preg_replace_callback('/\buuid\((\d+)\)/', static fn (array $m): string => "'" . Ids::of((int) $m[1]) . "'", $sql);
    }
}
