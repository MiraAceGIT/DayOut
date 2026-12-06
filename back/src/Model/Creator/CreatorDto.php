<?php
declare(strict_types=1);

namespace App\Model\Creator;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class CreatorDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $displayName,
        public ?string $description,
        public ?string $avatarUrl,
        public ?string $schoolName,
    ) {
        Invariant::check($this, [
            'id'          => 'uuid',
            'displayName' => 'required|string',
            'description' => 'nullable|string',
            'avatarUrl'   => 'nullable|filled|string',
            'schoolName'  => 'nullable|filled|string',
        ]);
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
