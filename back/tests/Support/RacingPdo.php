<?php
declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOStatement;

/**
 * PDO de test qui joue une requete concurrente : `beforeNextTransaction` s'execute (hors transaction, donc valide
 * aussitot) juste avant la prochaine transaction, comme si une autre requete HTTP s'etait glissee entre les
 * verifications du service et ses ecritures. `beforeNextUpdate` fait de meme juste avant le prochain UPDATE prepare
 * (ecriture sans transaction, ex. EventService::update).
 */
final class RacingPdo extends PDO
{
    public ?string $beforeNextTransaction = null;

    public ?string $beforeNextUpdate = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->beforeNextUpdate !== null && str_starts_with(ltrim($query), 'UPDATE')) {
            $sql = $this->beforeNextUpdate;
            $this->beforeNextUpdate = null;
            $this->exec($sql);
        }
        return parent::prepare($query, $options);
    }

    public function beginTransaction(): bool
    {
        if ($this->beforeNextTransaction !== null) {
            $sql = $this->beforeNextTransaction;
            $this->beforeNextTransaction = null;
            $this->exec($sql);
        }
        return parent::beginTransaction();
    }
}
