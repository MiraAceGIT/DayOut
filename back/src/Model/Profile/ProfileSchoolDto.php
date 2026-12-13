<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class ProfileSchoolDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $shortName,
    ) {
        Invariant::check($this, ['id' => 'uuid', 'name' => 'required|string', 'shortName' => 'nullable|filled|string']);
    }

    /** @return array{id: string, name: string, shortName: ?string} */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'shortName' => $this->shortName];
    }
}
