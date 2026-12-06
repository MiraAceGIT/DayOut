<?php
declare(strict_types=1);

namespace App\Core\Validation;

use RuntimeException;

final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors, string $message = 'Invalid input')
    {
        parent::__construct($message);
    }

    public static function field(string $field, string $message): self
    {
        return new self([$field => $message]);
    }
}
