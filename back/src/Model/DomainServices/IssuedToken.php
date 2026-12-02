<?php
declare(strict_types=1);

namespace App\Model\DomainServices;

use DateTimeImmutable;

final readonly class IssuedToken
{
    public function __construct(
        public string $value,
        public string $hash,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
