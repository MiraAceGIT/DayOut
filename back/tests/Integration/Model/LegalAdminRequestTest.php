<?php
declare(strict_types=1);

namespace Tests\Integration\Model;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Http\Kernel;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Response;
use PDO;
use Tests\Support\AppRouter;
use Tests\Support\FixedClock;
use Tests\Support\TestContainer;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Requete d'un administrateur deja authentifie (attribut user_id, que seul le futur middleware de token posera) :
 * routage, RequireAuth, Content-Type, validation, service et MariaDB, dans une transaction annulee a la fin.
 */
final class LegalAdminRequestTest extends TestCase
{
    private PDO $pdo;
    private Kernel $kernel;

    public function setUp(): void
    {
        $this->pdo = TestDatabase::pdo();
        $this->pdo->beginTransaction();
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Clock::class, static fn (): Clock => new FixedClock('2026-12-01 14:30:00'));
        $this->kernel = new Kernel(AppRouter::load($container), new Config());
    }

    public function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    private function patch(string $type, string $body, int $userId = 1, string $contentType = 'application/json'): Response
    {
        return $this->kernel->handle(new Request('PATCH', '/legal/' . $type, headers: ['content-type' => $contentType],
            rawBody: $body, attributes: [RequireAuth::USER_ID => $userId]));
    }

    /** @return array<string, mixed> */
    private function read(string $type): array
    {
        return json_decode((string) json_encode(self::payload($this->kernel->handle(new Request('GET', '/legal/' . $type)))['data']), true);
    }

    public function testAdminEditsMentionsAndThePublicReadShowsTheNewTextAndDate(): void
    {
        $cgu = $this->read('cgu');
        $response = $this->patch('mentions', '{"body_md":"## Hebergeur\n\nOVH, Roubaix","title":"Mentions legales DayOut"}');

        $this->assertSame(200, $response->status);
        $mentions = $this->read('mentions');
        $this->assertSame("## Hebergeur\n\nOVH, Roubaix", $mentions['body_md']);
        $this->assertSame('Mentions legales DayOut', $mentions['title']);
        $this->assertSame('2026-12-01T14:30:00+00:00', $mentions['updated_at']);
        $this->assertSame($cgu, $this->read('cgu'), 'the CGU are untouched');
    }

    public function testTheSameRequestEditsTheCgu(): void
    {
        $this->assertSame(200, $this->patch('cgu', '{"body_md":"Nouvelles CGU"}')->status);
        $this->assertSame('Nouvelles CGU', $this->read('cgu')['body_md']);
    }

    public function testNonAdminAccountsAreForbidden(): void
    {
        $before = $this->read('mentions');
        $userId = (int) ($this->pdo->query("SELECT id FROM users WHERE role <> 'admin' ORDER BY id LIMIT 1") ?: throw new \LogicException())->fetchColumn();
        $response = $this->patch('mentions', '{"body_md":"Pirate"}', $userId);

        $this->assertSame(403, $response->status);
        $this->assertSame('LEGAL_ADMIN_REQUIRED', self::payload($response)['error']['code']);
        $this->assertSame($before, $this->read('mentions'));
    }

    public function testMalformedOrInvalidBodiesChangeNothing(): void
    {
        $before = $this->read('mentions');
        $this->assertSame(415, $this->patch('mentions', 'body_md=Pirate', contentType: 'application/x-www-form-urlencoded')->status);
        $this->assertSame(400, $this->patch('mentions', '{"body_md":')->status);
        foreach (['{}', '{"body_md":""}', '{"body_md":null}', '{"title":"' . str_repeat('a', 161) . '"}', '{"slug":"privacy"}'] as $body) {
            $response = $this->patch('mentions', $body);
            $this->assertSame(422, $response->status, $body);
            $this->assertSame('VALIDATION_ERROR', self::payload($response)['error']['code'], $body);
        }
        $this->assertSame($before, $this->read('mentions'));
    }

    public function testAMissingPageIsNotFoundAndIsNeverCreatedByAnEdit(): void
    {
        $this->pdo->exec("DELETE FROM legal_pages WHERE slug = 'mentions-legales'");
        $read = $this->kernel->handle(new Request('GET', '/legal/mentions'));
        $edit = $this->patch('mentions', '{"body_md":"Nouveau"}');

        foreach ([$read, $edit] as $response) {
            $this->assertSame(404, $response->status);
            $this->assertSame('LEGAL_PAGE_NOT_FOUND', self::payload($response)['error']['code']);
        }
        $this->assertSame(0, (int) ($this->pdo->query("SELECT COUNT(*) FROM legal_pages WHERE slug = 'mentions-legales'") ?: throw new \LogicException())->fetchColumn());
    }

    public function testScriptsAreStoredAndReturnedAsPlainText(): void
    {
        $text = '<script>alert(1)</script> [x](javascript:alert(1))';
        $this->assertSame(200, $this->patch('mentions', (string) json_encode(['body_md' => $text]))->status);
        $this->assertSame($text, $this->read('mentions')['body_md']);
    }
}
