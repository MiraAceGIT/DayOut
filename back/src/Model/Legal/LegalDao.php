<?php
declare(strict_types=1);

namespace App\Model\Legal;

use App\Model\Common\Dao;

final class LegalDao extends Dao
{
    protected const TABLE = 'legal_pages';
    protected const PRIMARY_KEY = 'slug';
    protected const COLUMNS = ['slug', 'title', 'body_md', 'updated_at'];
    protected const FILLABLE = ['title', 'body_md'];
    protected const CASTS = [
        'updated_at' => 'datetime',
    ];

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->query()->where('slug', $slug)->first();
    }
}
