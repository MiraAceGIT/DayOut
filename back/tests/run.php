<?php
declare(strict_types=1);

// Les tests d'integration ne tournent que si TEST_DB_NAME est defini (fait par run.sh).
// COVERAGE_CLOVER=fichier.xml : couverture de back/src ecrite au format Clover (extension pcov).

use Tests\TestCase;
use Tests\TestServer;

// Les tests doivent echouer sur un warning PHP, pas le noyer dans un log.
set_error_handler(static function (int $type, string $message, string $file, int $line): bool {
    if ((error_reporting() & $type) === 0) {
        return false; // operateur @
    }
    throw new ErrorException($message, 0, $type, $file, $line);
});

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/vendor/autoload.php';

$args            = array_slice($_SERVER['argv'] ?? [], 1);
$unitOnly        = in_array('--unit', $args, true);
$integrationOnly = in_array('--integration', $args, true);
$filter          = array_values(array_filter($args, fn (string $a): bool => !str_starts_with($a, '--')))[0] ?? '';
$testDb          = (string) getenv('TEST_DB_NAME');

if ($integrationOnly && $testDb === '') {
    fwrite(STDERR, "--integration : TEST_DB_NAME absent (lancer tests/run.sh --integration).\n");
    exit(1);
}

$tmpDir = sys_get_temp_dir() . '/dayout-tests-' . bin2hex(random_bytes(4));
mkdir($tmpDir . '/logs', 0775, true);
putenv("LOG_PATH=$tmpDir/logs"); // herite par les sous-processus (fixtures)
putenv('TEST_TMP_DIR=' . $tmpDir);
App\Core\Log\Log::configure(App\Core\Log\Level::Debug, "$tmpDir/logs");

$suites = $integrationOnly ? [] : ['Unit' => __DIR__ . '/Unit'];
if (!$unitOnly && $testDb !== '') {
    $suites['Integration'] = __DIR__ . '/Integration';
} elseif (!$unitOnly) {
    echo "TEST_DB_NAME absent : tests d'integration ignores (lancer tests/run.sh).\n";
}

$server = null;
$exit   = 1;
try {
    if (isset($suites['Integration'])) {
        putenv("TEST_SERVER_LOG_PATH=$tmpDir/server-logs");
        $server = TestServer::start(APP_ROOT . '/public', [
            'DB_NAME'      => $testDb,
            'LOG_PATH'     => "$tmpDir/server-logs",
            'LOG_LEVEL'    => 'info',
            'APP_DEBUG'    => 'false',
            'DOCS_ENABLED' => 'false',
            'CORS_ORIGIN'  => Tests\HttpTestCase::ALLOWED_ORIGIN,
            // Les tests jouent le reverse proxy : X-Forwarded-For simule des clients differents.
            'TRUSTED_PROXIES' => '127.0.0.1',
            'HEALTH_TOKEN'    => Tests\Integration\Controller\HealthControllerTest::TOKEN,
            // Aucun appel externe en test : PRIM, OSRM et Open-Meteo injoignables, /routes et /weather répondent 503.
            'PRIM_URL'        => 'http://127.0.0.1:9',
            'OSRM_URL'        => 'http://127.0.0.1:9',
            'OPEN_METEO_URL'  => 'http://127.0.0.1:9',
            'CACHE_PATH'      => "$tmpDir/cache",
        ], "$tmpDir/server.out");
        putenv('TEST_BASE_URL=' . $server->baseUrl);
    }
    $clover = (string) getenv('COVERAGE_CLOVER');
    if ($clover !== '') {
        Tests\Support\Coverage::start();
    }
    $exit = runSuites($suites, $filter);
    if ($clover !== '') {
        Tests\Support\Coverage::writeClover($clover, APP_ROOT . '/src');
    }
} finally {
    $server?->stop();
    removeDir($tmpDir);
}
exit($exit);

/** @param array<string, string> $suites nom => dossier */
function runSuites(array $suites, string $filter): int
{
    $passed = $assertions = 0;
    $problems = [];
    $start = microtime(true);

    foreach ($suites as $suite => $dir) {
        echo "\n$suite\n";
        foreach (testFiles($dir) as $name) {
            $class = "Tests\\$suite\\" . str_replace('/', '\\', $name);
            $tests = array_filter(
                get_class_methods($class),
                fn (string $m): bool => str_starts_with($m, 'test') && ($filter === '' || str_contains("$name::$m", $filter))
            );
            if ($tests === []) {
                continue;
            }
            echo "  $name ";
            foreach ($tests as $method) {
                /** @var TestCase $test */
                $test = new $class();
                try {
                    $test->setUp();
                    $test->$method();
                    if ($test->assertions === 0) {
                        throw new Tests\AssertionFailed('Test made no assertion');
                    }
                    $passed++;
                    echo '.';
                } catch (Tests\AssertionFailed $e) {
                    $problems[] = ['FAIL', "$class::$method", $e->getMessage(), $e];
                    echo 'F';
                } catch (Throwable $e) {
                    $problems[] = ['ERROR', "$class::$method", $e::class . ': ' . $e->getMessage(), $e];
                    echo 'E';
                } finally {
                    $test->tearDown();
                }
                $assertions += $test->assertions;
            }
            echo "\n";
        }
    }

    foreach ($problems as $i => [$kind, $name, $message, $e]) {
        $where = testLocation($e);
        echo "\n" . ($i + 1) . ") $kind $name" . ($where !== '' ? " ($where)" : '') . "\n   " . str_replace("\n", "\n   ", $message) . "\n";
    }

    $total = $passed + count($problems);
    if ($total === 0) {
        echo "\nAucun test ne correspond au filtre.\n";
        return 1;
    }
    printf(
        "\n%s : %d/%d tests, %d assertions, %.2fs\n",
        $problems === [] ? 'OK' : 'ECHEC',
        $passed,
        $total,
        $assertions,
        microtime(true) - $start
    );
    return $problems === [] ? 0 : 1;
}

/**
 * @return list<string>
 */
function testFiles(string $dir): array
{
    $names = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (str_ends_with($file->getFilename(), 'Test.php')) {
            $relative = substr($file->getPathname(), strlen($dir) + 1, -4);
            $names[]  = str_replace('\\', '/', $relative);
        }
    }
    sort($names);
    return $names;
}

function testLocation(Throwable $e): string
{
    $frames = array_merge([['file' => $e->getFile(), 'line' => $e->getLine()]], $e->getTrace());
    foreach ($frames as $frame) {
        $file = $frame['file'] ?? '';
        if (preg_match('#[\\\\/]tests[\\\\/](Unit|Integration)[\\\\/]#', $file) === 1) {
            return 'tests/' . str_replace('\\', '/', substr($file, strpos($file, 'tests') + 6)) . ':' . $frame['line'];
        }
    }
    return '';
}

function removeDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        // @ : sous Windows, un fichier encore verrouille par le serveur ne doit pas faire echouer la suite.
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}
