<?php
declare(strict_types=1);

namespace App\Model\School;

use App\Core\Orm\Query\QueryBuilder;
use App\Model\Common\Dao;

final class SchoolDao extends Dao
{
    protected const TABLE = 'schools';

    protected const COLUMNS = ['id', 'name', 'short_name', 'email_domain', 'city', 'latitude', 'longitude'];

    protected const CASTS = ['id' => 'string'];

    /** @return list<array<string, mixed>> */
    public function listActive(): array
    {
        return array_values($this->active()->orderBy('name')->orderBy('id')->get());
    }

    public function findActiveById(string $id): ?array
    {
        return $this->active()->where('id', $id)->first();
    }

    public function activeDomainExists(string $domain): bool
    {
        return $this->active()->where('email_domain', $domain)->exists();
    }

    private function active(): QueryBuilder
    {
        return $this->query()->where('active', true);
    }
}
