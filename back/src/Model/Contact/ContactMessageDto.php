<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Core\Validation\Invariant;
use JsonSerializable;

final readonly class ContactMessageDto implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public ContactSubject $subject,
        public string $message,
        public bool $handled,
        public ?string $handledAt,
        public string $createdAt,
    ) {
        Invariant::check($this, [
            'id'        => 'uuid',
            'email'     => 'required|string',
            'message'   => 'required|string',
            'handledAt' => 'nullable|datetime',
            'createdAt' => 'required|datetime',
        ]);
    }

    /**
     * @return array{id: string, name: string, email: string, subject: string, message: string, handled: bool,
     *               handledAt: ?string, createdAt: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'subject' => $this->subject->value,
            'message' => $this->message,
            'handled' => $this->handled,
            'handledAt' => $this->handledAt,
            'createdAt' => $this->createdAt,
        ];
    }
}
