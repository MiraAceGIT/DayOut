<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Config;
use App\Core\Database;
use LogicException;
use PDO;

final class TestDatabase
{
    private static ?Config $config = null;

    public static function pdo(): PDO
    {
        return Database::open(self::config());
    }

    public static function config(): Config
    {
        $testDb = (string) getenv('TEST_DB_NAME');
        if ($testDb === '') {
            throw new LogicException('TEST_DB_NAME is not set (run tests/run.sh --integration)');
        }
        if (self::$config === null) {
            putenv("DB_NAME=$testDb");
            self::$config = require APP_ROOT . '/config/config.php';
        }
        return self::$config ?? throw new LogicException('config.php did not return a Config');
    }
}
