<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Faq;

use App\Controller\FaqController;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Model\Common\PageRequest;
use App\Model\Faq\FaqCreateDto;
use App\Model\Faq\FaqDto;
use App\Model\Faq\FaqException;
use App\Model\Faq\FaqSearchParams;
use App\Model\Faq\FaqService;
use App\Model\Faq\FaqUpdateDto;
use PDO;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class FaqServiceTest extends TestCase
{
    private PDO $pdo;
    private FaqService $service;

    public function setUp(): void
    {
        $this->pdo = Ids::sqlite();
        $this->pdo->exec('CREATE TABLE faq_entries (
            id TEXT PRIMARY KEY, question TEXT, answer TEXT, sort_order INTEGER, active INTEGER,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, role TEXT, banned INTEGER)');
        $this->pdo->exec("INSERT INTO users VALUES (uuid(1), 'admin', 0), (uuid(2), 'creator', 0), (uuid(3), 'participant', 0), (uuid(4), 'admin', 1)");
        $connection = new Connection($this->pdo);
        $this->service = TestContainer::create($connection)->get(FaqService::class);
    }

    /**
     * @param list<FaqDto> $entries
     * @return list<int>
     */
    private static function ids(array $entries): array
    {
        return array_map(static fn (FaqDto $e): int => Ids::numberOf($e->id), $entries);
    }

    public function testFiltersHiddenQuestionsAndOrdersByPositionThenId(): void
    {
        $this->pdo->exec("INSERT INTO faq_entries (id, question, answer, sort_order, active) VALUES
            (uuid(1), 'Derniere', 'C', 30, 1),
            (uuid(2), 'Cachee', 'Secret', 0, 0),
            (uuid(3), 'Premiere', 'A', 10, 1),
            (uuid(4), 'Deuxieme', 'B', 10, 1)");

        $page = $this->service->findMany(new FaqSearchParams());
        $entries = $page->items;
        $this->assertSame([3, 4, 1], self::ids($entries));
        $this->assertSame(['id', 'question', 'answer', 'sortOrder', 'active'], array_keys($entries[0]->jsonSerialize()));
        $this->assertSame(3, $page->total);
        $this->assertFalse($page->hasMore);
    }

    public function testReturnsAnEmptyListWhenNoneAreVisible(): void
    {
        $this->assertSame([], $this->service->findMany(new FaqSearchParams())->items);
        $this->pdo->exec("INSERT INTO faq_entries (id, question, answer, sort_order, active) VALUES (uuid(1), 'Cachee', 'Secret', 0, 0)");
        $this->assertSame(0, $this->service->findMany(new FaqSearchParams())->total);
    }

    public function testControllerPreservesTextForSafeRenderingByTheClient(): void
    {
        $text = '<script>alert("test")</script> & deja <b>inscrit</b> ?';
        $this->pdo->prepare('INSERT INTO faq_entries (id, question, answer, sort_order, active) VALUES (uuid(1), ?, ?, 1, 1)')->execute([$text, $text]);
        $response = (new FaqController($this->service))->findMany(new Request('GET', '/faq'));
        $json = json_decode(json_encode(self::payload($response), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([['id' => Ids::of(1), 'question' => $text, 'answer' => $text, 'sortOrder' => 1, 'active' => true]], $json['data']['items']);
    }

    public function testSearchCombinesTextIdsAndVisibilityBeforePagination(): void
    {
        $this->pdo->exec("INSERT INTO faq_entries (id, question, answer, sort_order, active) VALUES
            (uuid(1), 'Compte', 'Inscription ecole', 10, 1),
            (uuid(2), 'Inscription', 'Secret', 0, 0),
            (uuid(3), 'Inscription', 'Publique', 10, 1),
            (uuid(4), 'Autre', 'Sans rapport', 20, 1)");

        $page = $this->service->findMany(new FaqSearchParams(text: 'inscription', ids: [Ids::of(1), Ids::of(2), Ids::of(3)], page: new PageRequest(limit: 1)));
        $this->assertSame([1], self::ids($page->items));
        $this->assertSame(2, $page->total);
        $this->assertTrue($page->hasMore);
        $last = $this->service->findMany(new FaqSearchParams(text: 'inscription', page: new PageRequest(limit: 1, offset: 1)));
        $this->assertSame([3], self::ids($last->items));
        $this->assertFalse($last->hasMore);
        $past = $this->service->findMany(new FaqSearchParams(text: 'inscription', page: new PageRequest(offset: 5)));
        $this->assertSame([], $past->items);
        $this->assertSame(2, $past->total);
        $this->assertFalse($past->hasMore);
        $this->assertSame([3, 1], self::ids($this->service->findMany(new FaqSearchParams(text: 'inscription', page: new PageRequest(sortDir: 'desc')))->items));
        $this->assertSame([1], self::ids($this->service->findMany(new FaqSearchParams(text: 'inscription', ids: [Ids::of(1), Ids::of(2)]))->items));
    }

    public function testSearchTreatsSqlAndLikeMetacharactersAsLiteralText(): void
    {
        $this->pdo->exec("INSERT INTO faq_entries (id, question, answer, sort_order, active) VALUES
            (uuid(1), '100%_!', 'Oui', 0, 1), (uuid(2), '100abc', 'Non', 0, 1), (uuid(3), 'Cachee', '100%_!', 0, 0)");
        foreach (['%', '_', '!'] as $text) {
            $this->assertSame([1], self::ids($this->service->findMany(new FaqSearchParams(text: $text))->items));
        }
        $this->assertSame(0, $this->service->findMany(new FaqSearchParams(text: "' OR 1=1 --"))->total);
    }

    public function testAdminCanCreateEditHideReactivateAndDeleteAnEntry(): void
    {
        $entry = $this->service->create(FaqCreateDto::fromArray(['question' => 'Question', 'answer' => 'Reponse', 'id' => Ids::of(999)]), Ids::of(1));
        $this->assertNotSame(Ids::of(999), $entry->id);
        $this->assertSame(0, $entry->sortOrder);
        $this->assertTrue($entry->active);
        $this->assertSame($entry->jsonSerialize(), $this->service->findOne($entry->id)->jsonSerialize());

        $hidden = $this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => false, 'sortOrder' => 5]), Ids::of(1));
        $this->assertFalse($hidden->active);
        $this->assertSame('Reponse', $hidden->answer);
        $this->assertSame(5, $hidden->sortOrder);
        $this->assertThrows(FaqException::class, fn () => $this->service->findOne($entry->id));
        $this->assertSame(0, $this->service->findMany(new FaqSearchParams())->total);

        $updated = $this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => true, 'sortOrder' => 0, 'answer' => 'Nouvelle reponse']), Ids::of(1));
        $this->assertSame('Question', $updated->question);
        $this->assertSame('Nouvelle reponse', $updated->answer);
        $this->assertSame(0, $updated->sortOrder);
        $this->assertTrue($updated->active);
        $this->assertSame($updated->jsonSerialize(), $this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => true]), Ids::of(1))->jsonSerialize());

        $this->service->delete($entry->id, Ids::of(1));
        foreach ([
            fn () => $this->service->findOne($entry->id),
            fn () => $this->service->update($entry->id, FaqUpdateDto::fromArray(['answer' => 'x']), Ids::of(1)),
            fn () => $this->service->delete($entry->id, Ids::of(1)),
        ] as $action) {
            $error = $this->assertThrows(FaqException::class, $action);
            $this->assertSame('FAQ_NOT_FOUND', $error->errorCode);
            $this->assertSame(['id' => $entry->id], $error->details);
        }
    }

    public function testOnlyAnActiveAdminCanWrite(): void
    {
        $dto = FaqCreateDto::fromArray(['question' => 'Q', 'answer' => 'R', 'active' => false]);
        $entry = $this->service->create($dto, Ids::of(1));
        foreach ([Ids::of(2), Ids::of(3), Ids::of(4), Ids::of(999)] as $userId) {
            foreach ([
                fn () => $this->service->create($dto, $userId),
                fn () => $this->service->update($entry->id, FaqUpdateDto::fromArray(['active' => true]), $userId),
                fn () => $this->service->delete($entry->id, $userId),
            ] as $action) {
                $error = $this->assertThrows(FaqException::class, $action);
                $this->assertSame('FAQ_ADMIN_REQUIRED', $error->errorCode);
            }
        }
        $this->assertFalse($this->service->update($entry->id, FaqUpdateDto::fromArray(['answer' => 'Toujours cachee']), Ids::of(1))->active);
        $this->service->delete($entry->id, Ids::of(1));
        $this->assertSame(0, $this->service->findMany(new FaqSearchParams())->total);
    }

    public function testControllerReturnsRestStatusesAndCreatedEntry(): void
    {
        $controller = new FaqController($this->service);
        $create = $controller->create(new Request('POST', '/faq', headers: ['content-type' => 'application/json'],
            rawBody: '{"question":"Q","answer":"R"}', attributes: [RequireAuth::USER_ID => Ids::of(1)]));
        $this->assertSame(201, $create->status);
        $id = self::payload($create)['data']->id;
        $this->assertSame('Q', self::payload($create)['data']->question);

        $update = $controller->update(new Request('PATCH', '/faq/' . $id, headers: ['content-type' => 'application/json'],
            rawBody: '{"answer":"Modifiee"}', params: ['id' => (string) $id], attributes: [RequireAuth::USER_ID => Ids::of(1)]));
        $this->assertSame(200, $update->status);
        $this->assertSame('Modifiee', self::payload($update)['data']->answer);
        $read = $controller->findOne(new Request('GET', '/faq/' . $id, params: ['id' => (string) $id]));
        $this->assertSame(200, $read->status);
        $this->assertSame('Modifiee', self::payload($read)['data']->answer);

        $delete = $controller->delete(new Request('DELETE', '/faq/' . $id, params: ['id' => (string) $id], attributes: [RequireAuth::USER_ID => Ids::of(1)]));
        $this->assertSame(204, $delete->status);
        $this->assertSame(null, $delete->jsonBody());
    }
}
