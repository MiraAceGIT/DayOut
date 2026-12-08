<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Validation\Invariant;
use App\Core\Validation\Validator;

final readonly class FaqCreateDto
{
    public const RULES = [
        'question'   => 'required|string|max:255',
        'answer'     => 'required|string|max:16000',
        'sortOrder'  => 'int|min:0|max:' . Validator::INT_UNSIGNED_MAX,
        'active'     => 'bool',
    ];

    public function __construct(
        public string $question,
        public string $answer,
        public int $sortOrder = 0,
        public bool $active = true,
    ) {
        Invariant::check($this, self::RULES);
    }

    public static function fromArray(array $json): self
    {
        $clean = Validator::check($json, self::RULES);

        return new self(
            question: $clean['question'],
            answer: $clean['answer'],
            sortOrder: $clean['sortOrder'] ?? 0,
            active: $clean['active'] ?? true,
        );
    }
}
