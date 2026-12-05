<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route;

use App\Core\Http\Client\HttpClient;
use App\Core\Http\Client\HttpClientException;
use App\Core\Http\Client\HttpResponse;

final class FakeHttp implements HttpClient
{
    /** @var list<array{url: string, headers: array<string, string>}> */
    public array $calls = [];

    /** @var list<HttpResponse|HttpClientException> servies dans l'ordre ; la dernière est répétée */
    private array $responses = [];

    public function answers(int $status, mixed $json): self
    {
        $this->responses[] = new HttpResponse($status, json_encode($json, JSON_THROW_ON_ERROR));
        return $this;
    }

    public function fails(): self
    {
        $this->responses[] = new HttpClientException('Request to example.test failed');
        return $this;
    }

    public function get(string $url, array $headers, float $timeoutSeconds): HttpResponse
    {
        $this->calls[] = ['url' => $url, 'headers' => $headers];
        $next = count($this->responses) > 1 ? array_shift($this->responses) : ($this->responses[0] ?? new HttpClientException('No answer'));
        if ($next instanceof HttpClientException) {
            throw $next;
        }
        return $next;
    }

    /** @return array<string, string> */
    public function lastQuery(): array
    {
        parse_str((string) parse_url($this->calls[array_key_last($this->calls)]['url'], PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */
        return $query;
    }
}
