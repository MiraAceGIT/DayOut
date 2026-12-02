<?php
declare(strict_types=1);

namespace App\Model\Dto\User;

use App\Model\Enums\CreatorStatus;
use JsonSerializable;

final readonly class EmailVerificationDto implements JsonSerializable
{
    public function __construct(
        public bool $emailVerified,
        public CreatorStatus $creatorStatus,
    ) {
    }

    /** @return array{emailVerified: bool, creatorStatus: string} */
    public function jsonSerialize(): array
    {
        return ['emailVerified' => $this->emailVerified, 'creatorStatus' => $this->creatorStatus->value];
    }
}
