<?php
declare(strict_types=1);

namespace Tests;

use RuntimeException;

/** Vraies requetes HTTP sur le serveur demarre par tests/run.php (base de test, seed.sql). */
abstract class HttpTestCase extends TestCase
{
    /** Origine autorisee par le serveur de test (CORS_ORIGIN). */
    public const ALLOWED_ORIGIN = 'http://front.test';

    protected function get(string $path, array $headers = []): TestResponse
    {
        return $this->request('GET', $path, null, $headers);
    }

    protected function post(string $path, mixed $json = null, array $headers = []): TestResponse
    {
        return $this->request('POST', $path, $json, $headers);
    }

    /** @param array<string, string> $headers */
    protected function request(string $method, string $path, mixed $json = null, array $headers = [], ?string $rawBody = null): TestResponse
    {
        $body = $rawBody ?? ($json === null ? null : json_encode($json, JSON_THROW_ON_ERROR));
        if ($body !== null) {
            $headers += ['Content-Type' => 'application/json'];
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }

        $context = stream_context_create(['http' => [
            'method'          => $method,
            'header'          => implode("\r\n", $lines),
            'content'         => $body ?? '',
            'ignore_errors'   => true, // lire aussi le body des 4xx / 5xx
            'follow_location' => 0,
            'timeout'         => 10,
        ]]);

        $content = @file_get_contents(self::baseUrl() . $path, false, $context);
        // PHP < 8.4 : $http_response_header (absente si la requete echoue) ; PHP 8.4+ : la fonction.
        // @phpstan-ignore nullCoalesce.variable
        $raw     = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null);
        if ($content === false || !is_array($raw) || $raw === []) {
            throw new RuntimeException("No response for $method $path (test server down?)");
        }
        return self::parse($raw, $content);
    }

    protected function assertStatus(int $expected, TestResponse $response): void
    {
        $this->assertSame($expected, $response->status, 'HTTP status, body: ' . substr($response->body, 0, 300));
    }

    /**
     * Erreur au format Problem Details (RFC 9457) : Content-Type, membres obligatoires, title du statut, requestId egal
     * a X-Request-Id, pas d'enveloppe data. Retourne le corps (problem) pour des assertions supplementaires.
     */
    protected function assertError(int $status, string $code, TestResponse $response): array
    {
        $this->assertStatus($status, $response);
        $this->assertSame('application/problem+json; charset=utf-8', $response->header('Content-Type'), 'problem+json');
        $problem = $response->json();
        $this->assertSame($code, $problem['code'] ?? null, 'code, body: ' . substr($response->body, 0, 300));
        $this->assertSame(['about:blank', $status], [$problem['type'] ?? null, $problem['status'] ?? null]);
        $this->assertTrue(is_string($problem['title'] ?? null) && is_string($problem['detail'] ?? null), 'title and detail');
        $this->assertSame($response->header('X-Request-Id'), $problem['requestId'] ?? null, 'requestId = X-Request-Id');
        $this->assertArrayNotHasKey('data', $problem);
        $this->assertArrayNotHasKey('error', $problem);
        return $problem;
    }

    /**
     * errors[] d'un problem de validation, en champ => message (ordre garde).
     *
     * @return array<string, string>
     */
    protected static function fieldErrors(array $problem): array
    {
        $errors = [];
        foreach ($problem['errors'] ?? [] as $error) {
            $errors[$error['field']] = $error['message'];
        }
        return $errors;
    }

    /**
     * Entrees JSON d'un canal de log du serveur de test.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function readLog(string $channel): array
    {
        // Plusieurs fichiers si la suite traverse minuit UTC (un fichier par jour).
        $files = glob(getenv('TEST_SERVER_LOG_PATH') . "/$channel-*.log") ?: [];
        $this->assertTrue($files !== [], "$channel log file");

        $lines = array_merge(...array_map(
            fn (string $file): array => file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
            $files
        ));
        return array_map(fn (string $line): array => json_decode($line, true), $lines);
    }

    private static function baseUrl(): string
    {
        $url = getenv('TEST_BASE_URL');
        if ($url === false || $url === '') {
            throw new RuntimeException('TEST_BASE_URL is not set: run the suite with tests/run.sh');
        }
        return $url;
    }

    /** @param array<int, string> $raw lignes d'en-tete, statut en premier */
    private static function parse(array $raw, string $body): TestResponse
    {
        $status  = 0;
        $headers = [];
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status  = (int) $m[1];
                $headers = []; // reponse finale uniquement (ex. apres un 100 Continue)
                continue;
            }
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $headers[strtolower(trim($name))] = trim($value);
        }
        return new TestResponse($status, $headers, $body);
    }
}
