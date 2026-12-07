<?php
declare(strict_types=1);

namespace App\Model\Legal;

use JsonSerializable;

final readonly class LegalDto implements JsonSerializable
{
    public function __construct(
        public string $slug,
        public string $title,
        public string $content,
        public string $updatedAt,
    ) {
    }

    /** @return array{slug: string, title: string, content: string, updatedAt: string} */
    public function jsonSerialize(): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'content' => $this->content,
            'updatedAt' => $this->updatedAt,
        ];
    }
}
