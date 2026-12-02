<?php
declare(strict_types=1);

namespace App\Model\Dto\User;

use App\Model\Enums\CreatorStatus;
use JsonSerializable;

/** Reponse de POST /v1/email-verifications : `creatorStatus` dit au front si une demande createur attend un admin. */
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
