<?php
declare(strict_types=1);

namespace App\Model\Mappers;

use App\Model\Dto\Legal\LegalPageDto;
use App\Model\Dto\Legal\LegalPageUpdateDto;
use App\Model\Enums\LegalPageType;

final class LegalPageMapper
{
    public static function toDto(array $row, LegalPageType $type): LegalPageDto
    {
        return new LegalPageDto($type, $row['title'], $row['body_md'], $row['updated_at']);
    }

    /** @return array<string, mixed> seulement les champs envoyes (`provided`) */
    public static function toUpdateRow(LegalPageUpdateDto $dto): array
    {
        return array_intersect_key(['title' => $dto->title, 'body_md' => $dto->bodyMd], array_flip($dto->provided));
    }
}
