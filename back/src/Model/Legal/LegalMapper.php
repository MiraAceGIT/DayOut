<?php
declare(strict_types=1);

namespace App\Model\Legal;

final class LegalMapper
{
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
}
