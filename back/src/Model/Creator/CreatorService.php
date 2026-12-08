<?php
declare(strict_types=1);

namespace App\Model\Creator;

use App\Model\Common\PageDto;

final class CreatorService
{
    public function __construct(private readonly CreatorDao $creators)
    {
    }

    /** @return PageDto<CreatorDto> */
    public function findMany(CreatorSearchParams $params): PageDto
    {
        [$rows, $total] = $this->creators->findManyPublic($params);

        return PageDto::of(CreatorMapper::toDtos($rows), $params->page, $total);
    }

    /**
     * @param array<int, string> $userIds
     * @return array<string, CreatorDto> par id
     */
    public function findPublicByIds(array $userIds): array
    {
        return array_map(CreatorMapper::toDto(...), $this->creators->listPublicByIds($userIds));
    }
}
