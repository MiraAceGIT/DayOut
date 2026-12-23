<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Admin;

use App\Core\Orm\Connection;
use App\Core\Validation\ValidationException;
use App\Model\Admin\AdminException;
use App\Model\Admin\AdminService;
use App\Model\Admin\AdminUserDto;
use App\Model\Admin\AdminUserFindQuery;
use App\Model\Admin\AdminUserUpdateDto;
use PDO;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class AdminServiceTest extends TestCase
{
    private PDO $pdo;
    private AdminService $service;

    public function setUp(): void
    {
        $this->pdo = Ids::sqlite();
        $this->pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT)');
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, first_name TEXT, last_name TEXT, email TEXT, school_id TEXT,
            role TEXT, creator_status TEXT DEFAULT \'none\', banned INTEGER DEFAULT 0, created_at TEXT, reliability_score INTEGER DEFAULT 60)');
        $this->pdo->exec('CREATE TABLE attendance_events (id TEXT PRIMARY KEY, user_id TEXT, event_id TEXT, kind TEXT)');
        $this->pdo->exec('CREATE TABLE user_sessions (id TEXT PRIMARY KEY, user_id TEXT)');
        $this->pdo->exec('CREATE TABLE events (id TEXT PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE reports (id TEXT PRIMARY KEY, status TEXT)');
        $this->pdo->exec("INSERT INTO schools VALUES (uuid(50), 'Institut superieur', 'ISEP'), (uuid(51), 'EPITA', NULL)");
        $this->pdo->exec("INSERT INTO users (id, first_name, last_name, email, school_id, role, banned, created_at) VALUES
            (uuid(1), 'Ada', 'Admin', 'admin@dayout.local', NULL, 'admin', 0, '2026-01-01 00:00:00'),
            (uuid(2), 'Bob', 'Bde', 'bde@isep.fr', uuid(50), 'creator', 0, '2026-01-02 00:00:00'),
            (uuid(3), 'Lea', 'Martin', 'lea@epita.fr', uuid(51), 'participant', 0, '2026-01-03 00:00:00'),
            (uuid(4), 'Zoe', 'Suspendue', 'zoe@isep.fr', uuid(50), 'admin', 1, '2026-01-04 00:00:00')");
        $this->pdo->exec('INSERT INTO user_sessions VALUES (uuid(90), uuid(3))');
        $this->pdo->exec("INSERT INTO events VALUES (uuid(60)), (uuid(61))");
        $this->pdo->exec("INSERT INTO reports VALUES (uuid(70), 'open'), (uuid(71), 'in_review'), (uuid(72), 'resolved')");
        $this->service = TestContainer::create(new Connection($this->pdo))->get(AdminService::class);
    }

    /** @param array<string, mixed> $query @return list<int> */
    private function search(array $query): array
    {
        $items = $this->service->findUsers(AdminUserFindQuery::fromQuery($query), Ids::of(1))->items;
        return array_map(static fn (AdminUserDto $u): int => Ids::numberOf($u->id), $items);
    }

    public function testStatsCountUsersByRoleEventsAndPendingReports(): void
    {
        $this->assertSame(
            ['usersByRole' => ['participant' => 1, 'creator' => 1, 'admin' => 2], 'events' => 2, 'pendingReports' => 2],
            $this->service->stats(Ids::of(1)),
        );
    }

    public function testListsEveryAccountWithSchoolAndFilters(): void
    {
        $page = $this->service->findUsers(AdminUserFindQuery::fromQuery([]), Ids::of(1));
        $this->assertSame(4, $page->total);
        $this->assertSame([1, 2, 3, 4], array_map(static fn (AdminUserDto $u): int => Ids::numberOf($u->id), $page->items), 'sorted by last name');
        $this->assertSame(
            ['id' => Ids::of(2), 'firstName' => 'Bob', 'lastName' => 'Bde', 'email' => 'bde@isep.fr', 'schoolName' => 'ISEP',
                'role' => 'creator', 'suspended' => false, 'createdAt' => '2026-01-02T00:00:00+00:00',
                'reliabilityScore' => 60, 'reliabilityLevel' => 'newcomer'],
            $page->items[1]->jsonSerialize(),
        );
        $this->assertSame('EPITA', $page->items[2]->schoolName, 'full name without short name');
        $this->assertTrue($page->items[3]->suspended);

        $this->assertSame([3], $this->search(['q' => 'MARTIN']));
        $this->assertSame([2, 4], $this->search(['q' => '@isep.fr']));
        $this->assertSame([1, 4], $this->search(['role' => 'admin']));
        $this->assertSame([4], $this->search(['role' => 'admin', 'schoolId' => Ids::of(50)]));
        $this->assertSame([], $this->search(['q' => '%']));
        $this->assertSame([4, 3], $this->search(['sortBy' => 'createdAt', 'sortDir' => 'desc', 'limit' => 2]));
        foreach ([['role' => 'root'], ['schoolId' => 'x'], ['sortBy' => 'password_hash'], ['limit' => 101]] as $invalid) {
            $this->assertThrows(ValidationException::class, fn () => AdminUserFindQuery::fromQuery($invalid));
        }
    }

    public function testSuspendingClosesSessionsAndReactivatingRestores(): void
    {
        $suspended = $this->service->updateUser(Ids::of(3), AdminUserUpdateDto::fromArray(['suspended' => true]), Ids::of(1));
        $this->assertTrue($suspended->suspended);
        $this->assertSame(0, (int) ($this->pdo->query('SELECT COUNT(*) FROM user_sessions') ?: throw new \LogicException())->fetchColumn());

        $back = $this->service->updateUser(Ids::of(3), AdminUserUpdateDto::fromArray(['suspended' => false, 'role' => 'creator']), Ids::of(1));
        $this->assertFalse($back->suspended);
        $this->assertSame('creator', $back->role);
        $this->assertSame('approved', $this->creatorStatus(3), 'promoted creators can publish');
        $this->service->updateUser(Ids::of(3), AdminUserUpdateDto::fromArray(['role' => 'participant']), Ids::of(1));
        $this->assertSame('none', $this->creatorStatus(3), 'a later promotion is a new decision');
        $this->assertThrows(ValidationException::class, fn () => AdminUserUpdateDto::fromArray(['email' => 'x@y.fr']));
        $this->assertThrows(ValidationException::class, fn () => AdminUserUpdateDto::fromArray(['role' => null]));
    }

    private function creatorStatus(int $user): string
    {
        $statement = $this->pdo->prepare('SELECT creator_status FROM users WHERE id = ?');
        $statement->execute([Ids::of($user)]);
        return (string) $statement->fetchColumn();
    }

    public function testAdminCannotChangeOrDeleteOwnAccount(): void
    {
        foreach ([
            fn () => $this->service->updateUser(Ids::of(1), AdminUserUpdateDto::fromArray(['role' => 'participant']), Ids::of(1)),
            fn () => $this->service->updateUser(Ids::of(1), AdminUserUpdateDto::fromArray(['suspended' => true]), Ids::of(1)),
            fn () => $this->service->deleteUser(Ids::of(1), Ids::of(1)),
        ] as $action) {
            $this->assertSame('OWN_ACCOUNT', $this->assertThrows(AdminException::class, $action)->errorCode);
        }
        $this->assertSame('admin', $this->service->findUsers(AdminUserFindQuery::fromQuery(['q' => 'Ada']), Ids::of(1))->items[0]->role);
    }

    public function testDeleteAndUnknownUsers(): void
    {
        $this->service->deleteUser(Ids::of(3), Ids::of(1));
        $this->assertSame([], $this->search(['q' => 'Martin']));
        foreach ([
            fn () => $this->service->deleteUser(Ids::of(3), Ids::of(1)),
            fn () => $this->service->updateUser(Ids::of(3), AdminUserUpdateDto::fromArray(['suspended' => true]), Ids::of(1)),
        ] as $action) {
            $this->assertSame('USER_NOT_FOUND', $this->assertThrows(AdminException::class, $action)->errorCode);
        }
    }

    public function testOnlyActiveAdminsCanUseTheService(): void
    {
        foreach ([Ids::of(2), Ids::of(4)] as $actor) {
            foreach ([
                fn () => $this->service->stats($actor),
                fn () => $this->service->findUsers(AdminUserFindQuery::fromQuery([]), $actor),
                fn () => $this->service->deleteUser(Ids::of(3), $actor),
            ] as $action) {
                $this->assertSame('ADMIN_REQUIRED', $this->assertThrows(AdminException::class, $action)->errorCode);
            }
        }
    }
}
