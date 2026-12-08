<?php
declare(strict_types=1);

namespace App\Model\Legal;

final class LegalService
{
    public function __construct(private readonly LegalDao $legal)
    {
    }

    public function findBySlug(string $slug): LegalDto
    {
        $row = $this->legal->findBySlug($slug);

        return LegalMapper::toDto($row ?? throw LegalException::notFound($slug));
    }
}
