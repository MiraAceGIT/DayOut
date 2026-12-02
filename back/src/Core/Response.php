<?php
declare(strict_types=1);

namespace App\Core;

use App\Core\Log\Log;
use JsonException;

final class Response
{
    public const PROBLEM_CONTENT_TYPE = 'application/problem+json; charset=utf-8';

    /** Membres definis par la RFC 9457 et par notre contrat : jamais remplaces par une extension. */
    public const PROBLEM_MEMBERS = ['type', 'title', 'status', 'detail', 'instance', 'code', 'requestId', 'errors'];

    private const REASON_PHRASES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        409 => 'Conflict',
        410 => 'Gone',
        413 => 'Content Too Large',
        415 => 'Unsupported Media Type',
        422 => 'Unprocessable Content',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
    ];

    /** @param array<string, string> $headers */
    private function __construct(
        public readonly int $status,
        private readonly ?array $payload,
        private readonly array $headers = [],
        private readonly ?string $body = null,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, ['data' => $data]);
    }

    /** Body envoye tel quel, hors enveloppe `data` (page HTML, document OpenAPI). */
    public static function raw(string $body, string $contentType, int $status = 200): self
    {
        return new self($status, null, ['Content-Type' => $contentType], $body);
    }

    /**
     * Erreur au format Problem Details (RFC 9457), `application/problem+json`, sans enveloppe `data`.
     * `title` = libelle HTTP standard du statut (`type` vaut toujours about:blank). Les membres d'extension
     * (`$extensions`, deja en camelCase) ne remplacent jamais un membre reserve.
     *
     * @param list<array{field: string, message: string}> $errors   erreurs par champ, dans l'ordre de validation
     * @param array<string, mixed>                       $extensions membres supplementaires au premier niveau
     */
    public static function problem(
        int $status,
        string $code,
        string $detail,
        string $instance = '',
        string $requestId = '',
        array $errors = [],
        array $extensions = [],
    ): self {
        $problem = ['type' => 'about:blank', 'title' => self::reasonPhrase($status), 'status' => $status, 'detail' => $detail];
        if ($instance !== '') {
            $problem['instance'] = $instance;
        }
        $problem['code'] = $code;
        if ($requestId !== '') {
            $problem['requestId'] = $requestId;
        }
        if ($errors !== []) {
            $problem['errors'] = $errors;
        }
        foreach ($extensions as $name => $value) {
            if (!in_array($name, self::PROBLEM_MEMBERS, true)) {
                $problem[$name] = $value;
            }
        }
        return new self($status, $problem, ['Content-Type' => self::PROBLEM_CONTENT_TYPE]);
    }

    /** Libelle standard du statut (RFC 9110), repris tel quel dans `title`. */
    public static function reasonPhrase(int $status): string
    {
        return self::REASON_PHRASES[$status] ?? ($status >= 500 ? 'Internal Server Error' : 'Bad Request');
    }

    public static function noContent(): self
    {
        return new self(204, null);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->status, $this->payload, [$name => $value] + $this->headers, $this->body);
    }

    public function body(): ?string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }
        return null;
    }

    public function payload(): ?array
    {
        return $this->payload;
    }

    /**
     * Payload encode en JSON (null sans payload). JSON_PRESERVE_ZERO_FRACTION : un float reste un float
     * (48.0 et non 48), comme annonce par la spec.
     *
     * @throws JsonException valeur non encodable (UTF-8 invalide...)
     */
    public function jsonBody(): ?string
    {
        return $this->payload === null ? null : json_encode(
            $this->payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }

    public function send(): void
    {
        $body = null;
        $status = $this->status;
        // Defaut d'un payload JSON ; une erreur porte le sien (application/problem+json).
        $contentType = $this->header('Content-Type') ?? 'application/json; charset=utf-8';
        if ($this->payload !== null) {
            try {
                $body = $this->jsonBody();
            } catch (JsonException $e) {
                // Sinon le client recevrait un body vide avec le statut d'origine (ex. 200).
                $status = 500;
                $body = (string) json_encode(
                    ['type' => 'about:blank', 'title' => self::reasonPhrase(500), 'status' => 500,
                        'detail' => 'Response could not be encoded', 'code' => 'ENCODING_ERROR', 'requestId' => Log::requestId()],
                    JSON_UNESCAPED_SLASHES
                );
                $contentType = self::PROBLEM_CONTENT_TYPE;
                Log::error('Response encoding failed', ['exception' => $e]);
            }
        }

        http_response_code($status);
        // Version de PHP ajoutee par expose_php=On : rien a apprendre a un attaquant (a couper aussi dans php.ini).
        header_remove('X-Powered-By');
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        if ($body !== null) {
            header("Content-Type: $contentType");
            echo $body;
        } elseif ($this->body !== null) {
            echo $this->body; // Content-Type pose par raw()
        }
    }
}
