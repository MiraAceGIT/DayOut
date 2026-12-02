<?php
declare(strict_types=1);

namespace App\Model\Dto\Legal;

use App\Model\Enums\LegalPageType;
use JsonSerializable;

/** body_md est renvoye brut : le client l'affiche sans jamais l'interpreter comme du HTML. */
final readonly class LegalPageDto implements JsonSerializable
{
    public function __construct(
        public LegalPageType $type,
        public string $title,
        public string $bodyMd,
        public string $updatedAt,
    ) {
    }

    /** @return array{type: string, title: string, body_md: string, updated_at: string} */
    public function jsonSerialize(): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->title,
            'body_md' => $this->bodyMd,
            'updated_at' => $this->updatedAt,
        ];
    }
}
