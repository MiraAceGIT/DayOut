<?php
declare(strict_types=1);

namespace App\Model\Legal;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;

final readonly class LegalUpdateDto
{
    /** Bornes de `legal_pages` (title VARCHAR(160)) ; content garde une marge sous MEDIUMTEXT. */
    public const RULES = [
        'title'   => 'filled|string|max:160',
        'content' => 'filled|string|max:100000',
    ];

    /** Blanc Unicode (espace insecable, espaces fines, BOM, zero-width) : `filled` ne retire que les espaces ASCII. */
    private const UNICODE_BLANK = '/^[\s\p{Z}\x{200B}-\x{200D}\x{2060}\x{FEFF}]*$/u';

    /** @param list<string> $provided */
    public function __construct(
        public array $provided = [],
        public ?string $title = null,
        public ?string $content = null,
    ) {
        Invariant::that($this, $provided !== [] && array_diff($provided, array_keys(self::RULES)) === [], 'provided',
            'Must list at least one writable field');
        Invariant::check($this, array_intersect_key(self::RULES, array_flip($provided)));
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);
        if ($clean === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys(self::RULES)) . ')');
        }
        foreach ($clean as $field => $value) {
            if (preg_match(self::UNICODE_BLANK, $value) === 1) {
                throw ValidationException::field($field, 'This field cannot be empty');
            }
        }

        return new self(
            provided: array_keys($clean),
            title: $clean['title'] ?? null,
            content: $clean['content'] ?? null,
        );
    }
}
