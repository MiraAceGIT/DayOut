<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Http\DbErrorMapper;
use PDO;
use PDOException;
use Tests\Support\SeedIds;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/** Seed : le planning f3..01 contient l'evenement 1. Le trigger tient la limite meme si le service est contourne. */
final class PlanningRulesTest extends TestCase
{
    private const PLANNING = 'f3000000-0000-0000-0000-000000000001';

    private PDO $pdo;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    private function add(int $event): void
    {
        $this->pdo->prepare('INSERT INTO planning_events (planning_id, event_id) VALUES (?, ?)')->execute([self::PLANNING, SeedIds::event($event)]);
    }

    public function testAPlanningHoldsEightEventsAtMost(): void
    {
        foreach (range(2, 8) as $event) {
            $this->add($event);
        }

        $e = $this->assertThrows(PDOException::class, fn () => $this->add(9));
        $http = DbErrorMapper::toHttpException($e) ?? throw $e;
        $this->assertSame([409, 'PLANNING_FULL'], [$http->status, $http->errorCode]);
        $count = $this->pdo->query("SELECT COUNT(*) FROM planning_events WHERE planning_id = '" . self::PLANNING . "'");
        $this->assertSame(8, (int) ($count ?: throw new \LogicException())->fetchColumn());
    }
}
