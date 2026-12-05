<?php
declare(strict_types=1);

namespace App\Core\Http\Client;

final class StreamHttpClient implements HttpClient
{
    private const MAX_BYTES = 2_000_000;

    private const USER_AGENT = 'DayOut/1.0 (student events platform)';

    public function postForm(string $url, array $fields, float $timeoutSeconds): string
    {
        return $this->send($url, [
            'method'  => 'POST',
            'header'  => self::headers(['Content-Type' => 'application/x-www-form-urlencoded']),
            'content' => http_build_query($fields),
            'timeout' => $timeoutSeconds,
        ]);
    }

    public function get(string $url, array $headers, float $timeoutSeconds): string
    {
        return $this->send($url, ['method' => 'GET', 'header' => self::headers($headers), 'timeout' => $timeoutSeconds]);
    }

    /** @param array<string, string> $headers */
    private static function headers(array $headers): string
    {
        $lines = [];
        foreach ($headers + ['Accept' => 'application/json', 'User-Agent' => self::USER_AGENT] as $name => $value) {
            $lines[] = "$name: $value";
        }
        return implode("\r\n", $lines);
    }

    /** @param array<string, mixed> $http */
    private function send(string $url, array $http): string
    {
        $context = stream_context_create(['http' => $http + ['ignore_errors' => true, 'follow_location' => 0]]);
        $stream = @fopen($url, 'rb', false, $context);
        if ($stream === false) {
            throw new HttpClientException('Request failed: ' . (error_get_last()['message'] ?? 'unknown error'));
        }
        try {
            $status = self::status(stream_get_meta_data($stream)['wrapper_data'] ?? []);
            $body = stream_get_contents($stream, self::MAX_BYTES + 1);
            $timedOut = stream_get_meta_data($stream)['timed_out'];
        } finally {
            fclose($stream);
        }
        if ($body === false || $timedOut) {
            throw new HttpClientException('Response not read (timeout or network error)');
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw new HttpClientException('Response too large');
        }
        if ($status < 200 || $status > 299) {
            throw new HttpClientException("Unexpected status $status");
        }
        return $body;
    }

    /** @param mixed $headers */
    private static function status(mixed $headers): int
    {
        $status = 0;
        foreach (is_array($headers) ? $headers : [] as $line) {
            if (is_string($line) && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }
        return $status;
    }
}
