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
}
