<?php
declare(strict_types=1);

namespace App\Core;

use JsonException;
use LogicException;

final class Request
{
    public const REMOTE_ADDR = 'remote_addr';

    /** Taille maximale d'un corps de requete (image de couverture comprise). */
    public const MAX_BODY_BYTES = 2 * 1024 * 1024;

    private ?array $json = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @param array<string, string> $params
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $headers = [],
        private readonly string $rawBody = '',
        private readonly array $params = [],
        private readonly array $attributes = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($_SERVER[$key])) {
                $headers[$name] = (string) $_SERVER[$key];
            }
        }

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            self::normalizePath(
                (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'),
                self::basePath((string) ($_SERVER['SCRIPT_NAME'] ?? ''))
            ),
            $_GET,
            $headers,
            // Lu dans la limite (+1 octet pour reperer un depassement) : post_max_size ne borne pas un PUT.
            (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1),
            [],
            [self::REMOTE_ADDR => (string) ($_SERVER['REMOTE_ADDR'] ?? '')],
        );
    }

    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        if (trim($this->rawBody) === '') {
            return $this->json = [];
        }
        $type = strtolower(trim(explode(';', $this->header('content-type') ?? '')[0]));
        if ($type !== 'application/json' && !str_ends_with($type, '+json')) {
            throw HttpException::unsupportedMediaType();
        }
        try {
            $data = json_decode($this->rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw HttpException::badRequest('Invalid JSON body', [], $e);
        }
        if (!is_array($data)) {
            throw HttpException::badRequest('JSON body must be an object or array');
        }
        return $this->json = $data;
    }

    /** Corps brut d'un envoi de fichier, 415 hors des types acceptes ; le JSON passe par json(). @param list<string> $types */
    public function body(array $types): string
    {
        if (!in_array(strtolower(trim(explode(';', $this->header('content-type') ?? '')[0])), $types, true)) {
            throw HttpException::unsupportedMediaType();
        }
        return $this->rawBody;
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function param(string $name): string
    {
        return $this->params[$name] ?? throw new LogicException("Unknown route parameter '$name'");
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        return new self($this->method, $this->path, $this->query, $this->headers, $this->rawBody, $params, $this->attributes);
    }

    public function withAttribute(string $name, mixed $value): self
    {
        return new self($this->method, $this->path, $this->query, $this->headers, $this->rawBody, $this->params,
            [$name => $value] + $this->attributes);
    }

    private static function basePath(string $scriptName): string
    {
        $dir = str_replace('\\', '/', dirname($scriptName));
        return rtrim($dir, '/.');
    }

    private static function normalizePath(string $path, string $basePath): string
    {
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
        }
        return '/' . trim($path, '/');
    }
}
