<?php
declare(strict_types=1);

namespace App\Model\Contact;

final class ContactMessageMapper
{
    public static function toDto(array $row): ContactMessageDto
    {
        return new ContactMessageDto(
            id: $row['id'],
            name: $row['name'],
            email: $row['email'],
            subject: ContactSubject::from($row['subject']),
            message: $row['body'],
            handled: $row['handled'],
            handledAt: $row['handled_at'],
            createdAt: $row['created_at'],
        );
    }

    /** @return list<ContactMessageDto> */
    public static function toDtos(array $rows): array
    {
        return array_map(self::toDto(...), array_values($rows));
    }

    /** @return array<string, mixed> */
    public static function toRow(ContactMessageCreateDto $dto, ?string $userId): array
    {
        return [
            'user_id' => $userId,
            'name'    => $dto->name,
            'email'   => $dto->email,
            'subject' => $dto->subject->value,
            'body'    => $dto->message,
        ];
    }

    public static function toReceiptDto(ContactMessageCreateDto $dto): ContactReceiptDto
    {
        return new ContactReceiptDto($dto->name, $dto->email, $dto->subject);
    }
}
