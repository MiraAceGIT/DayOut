<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Contact;

use App\Core\Clock;
use App\Core\Orm\Connection;
use App\Model\Common\PageRequest;
use App\Model\Contact\ContactException;
use App\Model\Contact\ContactMessageCreateDto;
use App\Model\Contact\ContactMessageDto;
use App\Model\Contact\ContactMessageFindQuery;
use App\Model\Contact\ContactMessageService;
use PDO;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class ContactMessageServiceTest extends TestCase
{
    private PDO $pdo;
    private ContactMessageService $service;
    private FixedClock $clock;

    public function setUp(): void
    {
        $this->pdo = Ids::sqlite();
        $this->pdo->exec('CREATE TABLE contact_messages (
            id TEXT PRIMARY KEY, user_id TEXT NULL, name TEXT, email TEXT, subject TEXT, body TEXT,
            handled INTEGER NOT NULL DEFAULT 0, handled_at TEXT NULL, handled_by TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, role TEXT, banned INTEGER)');
        $this->pdo->exec("INSERT INTO users VALUES (uuid(1), 'admin', 0), (uuid(2), 'participant', 0), (uuid(3), 'admin', 1)");
        $this->clock = new FixedClock('2026-12-14 09:30:00');
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $this->service = $container->get(ContactMessageService::class);
    }

    private static function input(array $override = []): ContactMessageCreateDto
    {
        return ContactMessageCreateDto::fromArray($override + [
            'name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'question', 'message' => 'Bonjour, une question.',
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        return $this->select('SELECT user_id, name, email, subject, body, handled FROM contact_messages')->fetchAll(PDO::FETCH_ASSOC);
    }

    private function column(string $sql): mixed
    {
        return $this->select($sql)->fetchColumn();
    }

    private function select(string $sql): \PDOStatement
    {
        return $this->pdo->query($sql) ?: throw new \LogicException($sql);
    }

    /** @param list<ContactMessageDto> $messages @return list<int> */
    private static function ids(array $messages): array
    {
        return array_map(static fn (ContactMessageDto $m): int => Ids::numberOf($m->id), $messages);
    }

    public function testAMessageIsSavedWithTheAccountOfItsSender(): void
    {
        $receipt = $this->service->create(self::input(), Ids::of(2));
        $this->service->create(self::input(['email' => 'visiteur@gmail.com']), null);

        $this->assertSame(['name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'question'], $receipt->jsonSerialize());
        $this->assertSame([
            ['user_id' => Ids::of(2), 'name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'question', 'body' => 'Bonjour, une question.', 'handled' => 0],
            ['user_id' => null, 'name' => 'Lina Martin', 'email' => 'visiteur@gmail.com', 'subject' => 'question', 'body' => 'Bonjour, une question.', 'handled' => 0],
        ], $this->rows());
    }

    public function testABotGetsTheSameReceiptButNothingIsSaved(): void
    {
        $receipt = $this->service->create(self::input(['website' => 'https://spam.example']), null);

        $this->assertSame(['name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'question'], $receipt->jsonSerialize());
        $this->assertSame([], $this->rows());
    }

    public function testUnhandledMessagesComeFirstThenTheNewest(): void
    {
        $this->pdo->exec("INSERT INTO contact_messages (id, name, email, subject, body, handled, created_at) VALUES
            (uuid(1), 'A', 'a@isep.fr', 'other', 'Ancien non traite', 0, '2026-12-01 10:00:00'),
            (uuid(2), 'B', 'b@isep.fr', 'other', 'Recent traite', 1, '2026-12-10 10:00:00'),
            (uuid(3), 'C', 'c@isep.fr', 'report', 'Recent non traite', 0, '2026-12-09 10:00:00'),
            (uuid(4), 'D', 'd@isep.fr', 'other', 'Ancien traite', 1, '2026-11-01 10:00:00')");

        $page = $this->service->findMany(new ContactMessageFindQuery(), Ids::of(1));
        $this->assertSame([3, 1, 2, 4], self::ids($page->items));
        $this->assertSame(4, $page->total);

        $second = $this->service->findMany(new ContactMessageFindQuery(new PageRequest('createdAt', 'desc', 2, 2)), Ids::of(1));
        $this->assertSame([2, 4], self::ids($second->items));
        $this->assertFalse($second->hasMore);
    }

    public function testMarkingAsHandledKeepsTheFirstAdminAndDate(): void
    {
        $this->pdo->exec("INSERT INTO contact_messages (id, name, email, subject, body) VALUES (uuid(1), 'A', 'a@isep.fr', 'other', 'Message')");

        $handled = $this->service->markHandled(Ids::of(1), Ids::of(1));
        $this->assertTrue($handled->handled);
        $this->assertSame('2026-12-14T09:30:00+00:00', $handled->handledAt);

        $this->clock->advance('PT1H');
        $this->assertSame('2026-12-14T09:30:00+00:00', $this->service->markHandled(Ids::of(1), Ids::of(1))->handledAt, 'idempotent');
        $this->assertSame(Ids::of(1), $this->column('SELECT handled_by FROM contact_messages'));
    }

    public function testOnlyAnActiveAdminReadsOrHandlesMessages(): void
    {
        $this->pdo->exec("INSERT INTO contact_messages (id, name, email, subject, body) VALUES (uuid(1), 'A', 'a@isep.fr', 'other', 'Message')");

        foreach ([Ids::of(2), Ids::of(3)] as $actor) {
            foreach ([
                fn () => $this->service->findMany(new ContactMessageFindQuery(), $actor),
                fn () => $this->service->findOne(Ids::of(1), $actor),
                fn () => $this->service->markHandled(Ids::of(1), $actor),
            ] as $call) {
                $this->assertSame('CONTACT_ADMIN_REQUIRED', $this->assertThrows(ContactException::class, $call)->errorCode);
            }
        }
        $this->assertSame(0, (int) $this->column('SELECT handled FROM contact_messages'));
        $this->assertSame('CONTACT_MESSAGE_NOT_FOUND',
            $this->assertThrows(ContactException::class, fn () => $this->service->markHandled(Ids::of(9), Ids::of(1)))->errorCode);
    }
}
