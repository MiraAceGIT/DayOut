<?php
declare(strict_types=1);

namespace App\Model\Faq;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class FaqDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $question,
        public string $answer,
        public int $sortOrder,
        public bool $active,
    ) {
        Invariant::check($this, [
            'id'        => 'uuid',
            'question'  => 'required|string',
            'answer'    => 'required|string',
            'sortOrder' => 'int|min:0',
        ]);
    }

    /** @return array{id: string, question: string, answer: string, sortOrder: int, active: bool} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'question' => $this->question,
            'answer' => $this->answer,
            'sortOrder' => $this->sortOrder,
            'active' => $this->active,
        ];
    }
}
