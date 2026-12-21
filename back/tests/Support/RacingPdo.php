<?php
declare(strict_types=1);

namespace Tests\Support;

use PDOStatement;

/**
 * PDO de test qui joue une requete concurrente : `beforeNextTransaction` s'execute (hors transaction, donc valide
 * aussitot) juste avant la prochaine transaction, comme si une autre requete HTTP s'etait glissee entre les
 * verifications du service et ses ecritures. `beforeNextUpdate` fait de meme juste avant le prochain UPDATE prepare
 * (ecriture sans transaction, ex. EventService::update), et `beforeNextSavepoint` juste avant la prochaine transaction
 * ouverte par le service dans celle du test (Connection::transaction pose alors un SAVEPOINT).
 */
final class RacingPdo extends FixturePdo
{
    public ?string $beforeNextTransaction = null;

    public ?string $beforeNextUpdate = null;

    public ?string $beforeNextSavepoint = null;

    public function exec(string $statement): int|false
    {
        if ($this->beforeNextSavepoint !== null && str_starts_with(ltrim($statement), 'SAVEPOINT')) {
            $sql = $this->beforeNextSavepoint;
            $this->beforeNextSavepoint = null;
            parent::exec($sql);
        }
        return parent::exec($statement);
    }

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
