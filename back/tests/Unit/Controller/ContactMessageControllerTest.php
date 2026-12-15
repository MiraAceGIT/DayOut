<?php
declare(strict_types=1);

namespace Tests\Unit\Controller;

use App\Core\Config;
use App\Core\Http\Authenticator;
use App\Core\Http\Kernel;
use App\Core\Http\RequireAuth;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Response;
use Closure;
use PDO;
use Tests\Support\AppRouter;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

/** Routes contact de bout en bout (middlewares, controleur, service) sur SQLite, session simulee. */
final class ContactMessageControllerTest extends TestCase
{
    private const BODY = ['name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'question', 'message' => 'Bonjour, une question.'];

    private PDO $pdo;
    private Kernel $kernel;
    /** @var array{0: string, 1: string}|null compte connecte : [id, role] */
    private ?array $actor = null;

    public function setUp(): void
    {
        $this->pdo = Ids::sqlite();
        $this->pdo->exec('CREATE TABLE contact_messages (
            id TEXT PRIMARY KEY, user_id TEXT NULL, name TEXT, email TEXT, subject TEXT, body TEXT,
            handled INTEGER NOT NULL DEFAULT 0, handled_at TEXT NULL, handled_by TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, role TEXT, banned INTEGER)');
        $this->pdo->exec("INSERT INTO users VALUES (uuid(1), 'admin', 0), (uuid(2), 'participant', 0)");

        $container = TestContainer::create(new Connection($this->pdo));
        $actor = fn (): ?array => $this->actor;
        $container->set(Authenticator::class, static fn (): Authenticator => new class ($actor) implements Authenticator {
            public function __construct(private readonly Closure $actor)
            {
            }

            public function authenticate(Request $request): Request
            {
                $actor = ($this->actor)();
                return $actor === null ? $request
                    : $request->withAttribute(RequireAuth::USER_ID, $actor[0])->withAttribute(RequireAuth::USER_ROLE, $actor[1]);
            }
        });
        $this->kernel = new Kernel(AppRouter::load($container), new Config());
    }

    /** @param array<string, mixed>|null $body @param array<string, string> $query */
    private function send(string $method, string $path, ?array $body = null, array $query = []): Response
    {
        $headers = $body === null ? [] : ['content-type' => 'application/json'];
        return $this->kernel->handle(new Request($method, $path, $query, $headers, $body === null ? '' : (string) json_encode($body)));
    }

    /** Corps tel qu'un client le lit (DTO serialises). @return array<string, mixed> */
    private static function json(Response $response): array
    {
        return (array) json_decode((string) json_encode(self::payload($response)), true);
    }

    public function testAVisitorSendsAMessageAndASignedInSenderIsAttached(): void
    {
        $sent = $this->send('POST', '/v1/contact-messages', self::BODY);
        $this->assertSame(201, $sent->status);
        $this->assertSame(['name' => 'Lina Martin', 'email' => 'lina@isep.fr', 'subject' => 'question'], self::json($sent)['data']);

        $this->actor = [Ids::of(2), 'participant'];
        $this->assertSame(201, $this->send('POST', '/v1/contact-messages', self::BODY)->status);
        $senders = $this->pdo->query('SELECT user_id FROM contact_messages ORDER BY user_id IS NOT NULL')
            ?: throw new \LogicException('contact_messages unreadable');
        $this->assertSame([null, Ids::of(2)], $senders->fetchAll(PDO::FETCH_COLUMN));

        $invalid = $this->send('POST', '/v1/contact-messages', ['subject' => 'spam'] + self::BODY);
        $this->assertSame([422, 'VALIDATION_ERROR'], [$invalid->status, self::json($invalid)['code']]);
    }

    public function testAnAdminListsReadsAndHandlesAMessage(): void
    {
        $this->send('POST', '/v1/contact-messages', self::BODY);
        $this->actor = [Ids::of(1), 'admin'];

        $page = self::json($this->send('GET', '/v1/admin/contact-messages', query: ['limit' => '5']))['data'];
        $this->assertSame([1, 5, 0, false], [$page['total'], $page['limit'], $page['offset'], $page['hasMore']]);
        $id = $page['items'][0]['id'];
        $this->assertSame($page['items'][0], self::json($this->send('GET', "/v1/admin/contact-messages/$id"))['data']);

        $handled = $this->send('PATCH', "/v1/admin/contact-messages/$id", ['handled' => true]);
        $this->assertSame(200, $handled->status);
        $this->assertTrue(self::json($handled)['data']['handled']);
        $this->assertSame(422, $this->send('PATCH', "/v1/admin/contact-messages/$id", ['handled' => false])->status);

        $missing = $this->send('GET', '/v1/admin/contact-messages/' . Ids::of(99));
        $this->assertSame([404, 'CONTACT_MESSAGE_NOT_FOUND'], [$missing->status, self::json($missing)['code']]);
        $this->assertSame(422, $this->send('GET', '/v1/admin/contact-messages', query: ['limit' => '0'])->status);
    }

    public function testOnlyAdminsReachTheBackOffice(): void
    {
        $paths = [['GET', '/v1/admin/contact-messages', null], ['GET', '/v1/admin/contact-messages/' . Ids::of(1), null],
            ['PATCH', '/v1/admin/contact-messages/' . Ids::of(1), ['handled' => true]]];
        foreach ($paths as [$method, $path, $body]) {
            $this->assertSame(401, $this->send($method, $path, $body)->status, "$method $path");
        }
        $this->actor = [Ids::of(2), 'participant'];
        foreach ($paths as [$method, $path, $body]) {
            $this->assertSame('ROLE_REQUIRED', self::json($this->send($method, $path, $body))['code'], "$method $path");
        }
    }
}
