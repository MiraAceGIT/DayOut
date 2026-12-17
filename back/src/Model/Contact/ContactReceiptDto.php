<?php
declare(strict_types=1);

namespace App\Model\Contact;

use JsonSerializable;

/** Accuse de reception, construit depuis la saisie seule : meme reponse pour un robot pris au piege. */
final readonly class ContactReceiptDto implements JsonSerializable
{
    public function __construct(
        public string $name,
        public string $email,
        public ContactSubject $subject,
    ) {
    }

    /** @return array{name: string, email: string, subject: string} */
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'subject' => $this->subject->value,
        ];
    }
}
