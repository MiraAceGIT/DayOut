<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Core\Validation\Invariant;
use App\Core\Validation\Validator;

final readonly class ContactMessageCreateDto
{
    public const NAME_MAX = 100;

    public const MESSAGE_MIN = 10;

    public const MESSAGE_MAX = 5000;

    public const RULES = [
        'name'    => 'required|string|max:' . self::NAME_MAX,
        'email'   => 'required|string|max:190|email',
        'subject' => 'required|string|' . ContactSubject::RULE,
        'message' => 'required|string|min:' . self::MESSAGE_MIN . '|max:' . self::MESSAGE_MAX,
        'website' => 'nullable|string|max:500',
    ];

    public function __construct(
        public string $name,
        public string $email,
        public ContactSubject $subject,
        public string $message,
        public bool $botTrapFilled = false,
    ) {
        Invariant::check($this, array_intersect_key(self::RULES, array_flip(['name', 'email', 'message'])));
    }

    public static function fromArray(array $json): self
    {
        foreach (['name', 'email', 'message'] as $field) {
            if (isset($json[$field]) && is_string($json[$field])) {
                $json[$field] = trim($json[$field]);
            }
        }
        if (isset($json['email']) && is_string($json['email'])) {
            $json['email'] = mb_strtolower($json['email']);
        }

        $clean = Validator::check($json, self::RULES);

        return new self(
            name: $clean['name'],
            email: $clean['email'],
            subject: ContactSubject::from($clean['subject']),
            message: $clean['message'],
            botTrapFilled: trim((string) ($clean['website'] ?? '')) !== '',
        );
    }
}
