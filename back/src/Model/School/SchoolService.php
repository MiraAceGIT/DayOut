<?php
declare(strict_types=1);

namespace App\Model\School;

final class SchoolService
{
    public function __construct(private readonly SchoolDao $schools)
    {
    }

    /** @return list<SchoolDto> */
    public function findActive(): array
    {
        return SchoolMapper::toDtos($this->schools->listActive());
    }
}
