<?php
declare(strict_types=1);

namespace App\Core\Http\Client;

final readonly class HttpResponse
{
    public function __construct(public int $status, public string $body)
    {
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status <= 299;
    }

    public function json(): mixed
    {
        return json_decode($this->body, true);
    }
}
