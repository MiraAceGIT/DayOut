<?php
declare(strict_types=1);

namespace App\Model\Dto\Creator;

use JsonSerializable;

final readonly class CreatorDto implements JsonSerializable
{
    public function __construct(
        public string $id, // UUID v7 public (users.public_id), jamais l'id auto-incremente
        public string $displayName,
        public ?string $description,
        public ?string $avatarUrl,
        public ?string $schoolName,
    ) {
    }

    /** @return array{id: string, displayName: string, description: ?string, avatarUrl: ?string, schoolName: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'displayName' => $this->displayName,
            'description' => $this->description,
            'avatarUrl' => $this->avatarUrl,
            'schoolName' => $this->schoolName,
        ];
    }
}
