<?php
declare(strict_types=1);

namespace App\Model\Legal;

final class LegalMapper
{
    /** Champ JSON => colonne. */
    private const FIELD_COLUMNS = ['title' => 'title', 'content' => 'body_md'];

    /** @param array<string, mixed> $row */
    public static function toDto(array $row): LegalDto
    {
        return new LegalDto(
            slug: (string) $row['slug'],
            title: (string) $row['title'],
            content: (string) $row['body_md'],
            updatedAt: (string) $row['updated_at'],
        );
    }

    /** Seuls les champs envoyes. @return array<string, string|null> */
    public static function toUpdateRow(LegalUpdateDto $dto): array
    {
        $columns = array_values(array_intersect_key(self::FIELD_COLUMNS, array_flip($dto->provided)));

        return array_intersect_key(['title' => $dto->title, 'body_md' => $dto->content], array_flip($columns));
    }
}
