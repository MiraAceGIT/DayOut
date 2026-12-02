<?php
declare(strict_types=1);

namespace App\Model\Dao\Legal;

use App\Model\Dao\Dao;

final class LegalPage extends Dao
{
    protected const TABLE = 'legal_pages';
    protected const PRIMARY_KEY = 'slug';
    protected const COLUMNS = ['slug', 'title', 'body_md', 'updated_at'];
    /** Le slug fixe la page ; updated_at est pose par le serveur. */
    protected const FILLABLE = ['title', 'body_md'];
    protected const CASTS = ['updated_at' => 'datetime'];

    public function findBySlug(string $slug): ?array
    {
        return $this->find($slug);
    }
}
