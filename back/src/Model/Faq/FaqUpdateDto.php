<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Validation\Invariant;
use App\Core\Validation\ValidationException;
use App\Core\Validation\Validator;

final readonly class FaqUpdateDto
{
    /** @return array<string, string> */
    public static function rules(): array
    {
        return Validator::forUpdate(FaqCreateDto::RULES);
    }

    /** @param list<string> $provided */
    public function __construct(
        public array $provided = [],
        public ?string $question = null,
        public ?string $answer = null,
        public ?int $sortOrder = null,
        public ?bool $active = null,
    ) {
        Invariant::that($this, $provided !== [] && array_diff($provided, array_keys(self::rules())) === [], 'provided',
            'Must list at least one writable field');
        Invariant::check($this, array_intersect_key(self::rules(), array_flip($provided)));
    }

    public static function fromArray(array $json): self
    {
        $rules = self::rules();
        $clean = Validator::check($json, $rules);
        if ($clean === []) {
            throw ValidationException::field('body', 'No writable field (allowed: ' . implode(', ', array_keys($rules)) . ')');
        }

        return new self(
            provided: array_keys($clean),
            question: $clean['question'] ?? null,
            answer: $clean['answer'] ?? null,
            sortOrder: $clean['sortOrder'] ?? null,
            active: $clean['active'] ?? null,
        );
    }
}
