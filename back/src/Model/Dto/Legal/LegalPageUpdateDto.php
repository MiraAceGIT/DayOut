<?php
declare(strict_types=1);

namespace App\Model\Dto\Legal;

use App\Core\ValidationException;
use App\Core\Validator;

final readonly class LegalPageUpdateDto
{
    /** Bornes de `legal_pages` (title VARCHAR(160)) ; body_md garde une marge sous MEDIUMTEXT. */
    public const RULES = [
        'title'   => 'filled|string|max:160',
        'body_md' => 'filled|string|max:100000',
    ];

    /** @param list<string> $provided */
    public function __construct(
        public array $provided = [],
        public ?string $title = null,
        public ?string $bodyMd = null,
    ) {
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);
        if ($clean === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys(self::RULES)) . ')');
        }

        return new self(
            provided: array_keys($clean),
            title: $clean['title'] ?? null,
            bodyMd: $clean['body_md'] ?? null,
        );
    }
}
