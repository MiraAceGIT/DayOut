<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Session;

use App\Controller\Middleware\SessionAuthenticator;
use App\Controller\SessionController;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Container;
use App\Core\ErrorKind;
use App\Core\Http\RequireAuth;
use App\Core\Http\SessionCookie;
use App\Core\HttpException;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Validation\ValidationException;
use App\Model\Session\AuthException;
use App\Model\Session\LoginDto;
use App\Model\Session\SessionService;
use App\Model\Session\VerificationLinkService;
use App\Shared\Password;
use App\Shared\SecureToken;
use PDO;
use PDOStatement;
use RuntimeException;
use Tests\Support\FakeMailer;
use Tests\Support\FixedClock;
use Tests\Support\FixturePdo;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class SessionServiceTest extends TestCase
{
    /** Mot de passe des comptes du seed, hash de cout 10 comme dans infra/sql/seed.sql. */
    private const PASSWORD = 'Password!2026';
    private const SEED_HASH = '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6';

    private PDO $pdo;
    private FixedClock $clock;
    private FakeMailer $mailer;
    private Container $container;
    private SessionService $sessions;

    public function setUp(): void
    {
        $this->pdo = new FixturePdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec("CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT, email_domain TEXT UNIQUE, city TEXT, latitude REAL, longitude REAL, active INTEGER DEFAULT 1)");
        $this->pdo->exec("CREATE TABLE users (id TEXT PRIMARY KEY, email TEXT UNIQUE, password_hash TEXT,
            first_name TEXT, role TEXT, creator_status TEXT, email_verified INTEGER, banned INTEGER DEFAULT 0, last_login_at TEXT, school_id TEXT REFERENCES schools(id))");
        $this->pdo->exec('CREATE TABLE user_sessions (id TEXT PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
            token_hash TEXT UNIQUE, csrf_token TEXT, expires_at TEXT, last_seen_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->pdo->exec('CREATE TABLE email_verifications (id TEXT PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
            token_hash TEXT UNIQUE, expires_at TEXT, used_at TEXT)');
        $this->pdo->exec("INSERT INTO schools (id, name, short_name, email_domain, city, latitude, longitude) VALUES
            (uuid(1), 'ISEP', 'ISEP', 'isep.fr', 'Issy-les-Moulineaux', 48.8243, 2.281),
            (uuid(12), 'ESILV', 'ESILV', 'devinci.fr', 'Courbevoie', 48.8921, 2.2375),
            (uuid(13), 'EFREI', 'EFREI', 'efrei.net', 'Villejuif', 48.7883, 2.363)");
        $statement = $this->pdo->prepare('INSERT INTO users (id, email, password_hash, first_name, role, creator_status, email_verified, school_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)') ?: throw new RuntimeException('prepare failed');
        foreach ([
            [1, 'admin@dayout.local', 'Alice', 'admin', 'none', 1, null],
            [2, 'bde.isep@isep.fr', 'BDE', 'creator', 'approved', 1, 1],
            [5, 'pending@efrei.net', 'Pia', 'participant', 'pending', 1, 13],
            [6, 'yovanne@isep.fr', 'Yovanne', 'participant', 'none', 1, 1],
            [14, 'unverified@devinci.fr', 'Uma', 'participant', 'pending', 0, 12],
        ] as [$id, $email, $name, $role, $status, $verified, $schoolId]) {
            $statement->execute([Ids::of($id), $email, self::SEED_HASH, $name, $role, $status, $verified, $schoolId === null ? null : Ids::of($schoolId)]);
        }

        $this->clock = new FixedClock();
        $this->mailer = new FakeMailer();
        $this->container = TestContainer::create(new Connection($this->pdo));
        $this->container->set(Clock::class, fn (): Clock => $this->clock);
        $this->container->set(Mailer::class, fn (): Mailer => $this->mailer);
        $this->container->set(Config::class, static fn (): Config => new Config(frontUrl: 'https://front.dayout.test'));
        $this->sessions = $this->container->get(SessionService::class);
    }

    private static function login(string $email, string $password = self::PASSWORD): LoginDto
    {
        return LoginDto::fromArray(['email' => $email, 'password' => $password]);
    }

    private function authenticator(): SessionAuthenticator
    {
        return $this->container->get(SessionAuthenticator::class);
    }

    private static function request(string $method, array $headers = []): Request
    {
        return new Request($method, '/v1/faq', headers: $headers);
    }

    private function sql(string $sql): PDOStatement
    {
        return $this->pdo->query($sql) ?: throw new RuntimeException("Query failed: $sql");
    }

    private function sessionCount(): int
    {
        return (int) $this->sql('SELECT COUNT(*) FROM user_sessions')->fetchColumn();
    }

    public function testTheThreeRolesSignInAndTheSessionCarriesNoSecretButTheCsrfToken(): void
    {
        foreach (['admin@dayout.local' => 'admin', ' BDE.ISEP@isep.fr ' => 'creator', 'yovanne@isep.fr' => 'participant'] as $email => $role) {
            $opened = $this->sessions->login(self::login($email));
            $this->assertSame($role, $opened->session->user->role->value, $email);
            $this->assertTrue(SecureToken::isWellFormed($opened->token));
            $this->assertSame(28800, $opened->ttlSeconds, '8 h');
            $this->assertSame(false, str_contains((string) json_encode($opened->session), $opened->token), 'no session token in the JSON');
            $this->assertSame(['user', 'csrfToken', 'expiresAt'], array_keys($opened->session->jsonSerialize()));
            $this->assertSame('2026-11-23T18:00:00+00:00', $opened->session->expiresAt);
        }
        $userJson = $opened->session->user->jsonSerialize();
        $this->assertSame(Ids::of(6), $userJson['id']);
        $this->assertSame('Yovanne', $userJson['firstName']);
        $this->assertSame('participant', $userJson['role']);
        $this->assertSame('none', $userJson['creatorStatus']);
        $school = $userJson['school'];
        $this->assertTrue($school instanceof \App\Model\Session\SessionSchoolDto, 'user has a school');
        /** @var \App\Model\Session\SessionSchoolDto $school */
        $this->assertSame(Ids::of(1), $school->id, 'school id');
        $this->assertSame('ISEP', $school->shortName, 'school name');
        $this->assertTrue(abs(48.8243 - $school->latitude) < 0.0001, 'school latitude');
        $this->assertTrue(abs(2.281 - $school->longitude) < 0.0001, 'school longitude');
        $stored = $this->sql('SELECT token_hash FROM user_sessions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(SecureToken::hash($opened->token), $stored[2], 'only the SHA-256 of the cookie is stored');
    }

    public function testAWrongPasswordAndAnUnknownEmailGetTheSameAnswer(): void
    {
        foreach ([self::login('yovanne@isep.fr', 'Mauvais!2026'), self::login('personne@isep.fr')] as $dto) {
            $error = $this->assertThrows(AuthException::class, fn () => $this->sessions->login($dto));
            $this->assertSame(['INVALID_CREDENTIALS', ErrorKind::Unauthorized], [$error->errorCode, $error->kind]);
        }
        $this->assertSame(0, $this->sessionCount());
    }

    public function testSuspendedAndUnconfirmedAccountsAreRefusedOnlyAfterTheRightPassword(): void
    {
        $this->pdo->exec('UPDATE users SET banned = 1 WHERE id = uuid(6)');
        $this->assertSame('ACCOUNT_SUSPENDED', $this->assertThrows(AuthException::class, fn () => $this->sessions->login(self::login('yovanne@isep.fr')))->errorCode);
        $this->assertSame('INVALID_CREDENTIALS', $this->assertThrows(AuthException::class,
            fn () => $this->sessions->login(self::login('yovanne@isep.fr', 'Mauvais!2026')))->errorCode, 'a stranger learns nothing');
        $this->assertSame('EMAIL_NOT_VERIFIED', $this->assertThrows(AuthException::class, fn () => $this->sessions->login(self::login('unverified@devinci.fr')))->errorCode);
    }

    public function testAPendingCreatorSignsIn(): void
    {
        $user = $this->sessions->login(self::login('pending@efrei.net'))->session->user;
        $this->assertSame(['participant', 'pending'], [$user->role->value, $user->creatorStatus->value]);
    }

    public function testAdminWithoutSchoolHasNullSchool(): void
    {
        $user = $this->sessions->login(self::login('admin@dayout.local'))->session->user;
        $this->assertSame(null, $user->school, 'admin has no school');
    }

    public function testAnOldCostHashIsReplacedAndTheLoginDateRecorded(): void
    {
        $this->sessions->login(self::login('yovanne@isep.fr'));
        $row = $this->sql('SELECT password_hash, last_login_at FROM users WHERE id = uuid(6)')->fetch();
        $this->assertSame(false, Password::needsRehash((string) $row['password_hash']), 'rehashed at the current cost');
        $this->assertTrue(Password::verify(self::PASSWORD, (string) $row['password_hash']));
        $this->assertSame('2026-11-23 10:00:00', $row['last_login_at']);
    }

    public function testSigningInAgainClosesThePreviousSession(): void
    {
        $first = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        $second = $this->sessions->login(self::login('yovanne@isep.fr'), $first)->token;
        $this->assertSame(null, $this->sessions->find($first), 'a copied old cookie is useless');
        $this->assertSame(Ids::of(6), $this->sessions->find($second)?->userId);
        $this->assertSame(1, $this->sessionCount());
    }

    public function testASessionEndsWhenItExpiresOrTheAccountIsSuspendedAndLogoutForgetsIt(): void
    {
        $token = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        $this->assertSame(Ids::of(6), $this->sessions->find($token)?->userId);

        $this->pdo->exec('UPDATE users SET banned = 1 WHERE id = uuid(6)');
        $this->assertSame(null, $this->sessions->find($token), 'a suspension cuts the open sessions');
        $this->assertSame(0, $this->sessionCount(), 'and deletes them, not only refuses them');
        $this->pdo->exec('UPDATE users SET banned = 0 WHERE id = uuid(6)');

        $expiring = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        for ($i = 0; $i < 16; $i++) {
            $this->clock->advance('PT29M');
            $this->assertSame(Ids::of(6), $this->sessions->find($expiring)?->userId, 'active: still open');
        }
        $this->clock->advance('PT29M');
        $this->assertSame(null, $this->sessions->find($expiring), 'expired after 8 h, even if active');
        $this->clock->advance('PT1M');

        $other = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        $this->sessions->logout($other, Ids::of(6));
        $this->assertSame(null, $this->sessions->find($other));
        $this->assertSame(0, $this->sessionCount(), 'the expired one is purged at login');
    }

    public function testASessionEndsAfter30MinutesWithoutRequestAndActivityIsRecordedOncePerMinute(): void
    {
        $token = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        $lastSeen = fn (): string => (string) $this->sql('SELECT last_seen_at FROM user_sessions')->fetchColumn();
        $this->assertSame('2026-11-23 10:00:00', $lastSeen());

        $this->clock->advance('PT59S');
        $this->sessions->find($token);
        $this->assertSame('2026-11-23 10:00:00', $lastSeen(), 'no write on every request');
        $this->clock->advance('PT1S');
        $this->sessions->find($token);
        $this->assertSame('2026-11-23 10:01:00', $lastSeen());

        $this->clock->advance('PT30M');
        $this->assertSame(null, $this->sessions->find($token), '30 min without request');

        $this->sessions->login(self::login('admin@dayout.local'));
        $this->assertSame(1, $this->sessionCount(), 'the idle one is purged at login');
    }

    public function testClosingAllSessionsOfAnAccountSignsItOutEverywhereOnly(): void
    {
        $laptop = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        $phone = $this->sessions->login(self::login('yovanne@isep.fr'))->token;
        $admin = $this->sessions->login(self::login('admin@dayout.local'))->token;

        $this->sessions->closeAllOf(Ids::of(6), 'password_changed');

        $this->assertSame([null, null], [$this->sessions->find($laptop), $this->sessions->find($phone)]);
        $this->assertSame(Ids::of(1), $this->sessions->find($admin)?->userId, 'other accounts untouched');
    }

    public function testTheCookieAuthenticatesAndWritesNeedTheCsrfToken(): void
    {
        $opened = $this->sessions->login(self::login('admin@dayout.local'));
        $cookie = ['cookie' => 'theme=dark; ' . SessionCookie::NAME . '=' . $opened->token];

        $read = $this->authenticator()->authenticate(self::request('GET', $cookie));
        $this->assertSame([Ids::of(1), 'admin'], [$read->attribute(RequireAuth::USER_ID), $read->attribute(RequireAuth::USER_ROLE)]);

        foreach ([[], ['x-csrf-token' => 'faux']] as $csrf) {
            $error = $this->assertThrows(HttpException::class, fn () => $this->authenticator()->authenticate(self::request('POST', $cookie + $csrf)));
            $this->assertSame([403, 'CSRF_TOKEN_INVALID'], [$error->status, $error->errorCode]);
        }
        $write = $this->authenticator()->authenticate(self::request('DELETE', $cookie + ['x-csrf-token' => $opened->session->csrfToken]));
        $this->assertSame(Ids::of(1), $write->attribute(RequireAuth::USER_ID));

        $bearer = $this->authenticator()->authenticate(self::request('POST', ['authorization' => 'Bearer ' . $opened->token]));
        $this->assertSame(Ids::of(1), $bearer->attribute(RequireAuth::USER_ID), 'Bearer: no CSRF, a browser never sends it on its own');

        foreach ([[], ['cookie' => SessionCookie::NAME . '=' . str_repeat('0', 64)], ['cookie' => SessionCookie::NAME . '=../x'],
            ['authorization' => 'Bearer abc']] as $headers) {
            $this->assertSame(null, $this->authenticator()->authenticate(self::request('POST', $headers))->attribute(RequireAuth::USER_ID),
                'unknown or malformed token: a visitor, no CSRF error');
        }
    }

    public function testControllerSetsAndClearsTheCookieAndNeverCachesASession(): void
    {
        $controller = $this->container->get(SessionController::class);
        $created = $controller->create(new Request('POST', '/v1/sessions', headers: ['content-type' => 'application/json'],
            rawBody: (string) json_encode(['email' => 'yovanne@isep.fr', 'password' => self::PASSWORD])));
        $this->assertSame([201, 'no-store', '/v1/sessions/current'], [$created->status, $created->header('Cache-Control'), $created->header('Location')]);
        $cookie = (string) $created->header('Set-Cookie');
        $this->assertSame(1, preg_match('/^dayout_session=([0-9a-f]{64}); Max-Age=28800; Path=\/; HttpOnly; SameSite=Lax$/', $cookie, $match), $cookie);

        $anonymous = $controller->findCurrent(self::request('GET'));
        $this->assertSame([['data' => null], 'no-store'], [$anonymous->payload(), $anonymous->header('Cache-Control')], 'a visitor gets null, never 401');
        $this->assertSame(null, $anonymous->header('Set-Cookie'), 'no cookie, nothing to clear');
        $stale = $controller->findCurrent(self::request('GET', ['cookie' => SessionCookie::NAME . '=' . str_repeat('a', 64)]));
        $this->assertSame([['data' => null], 'dayout_session=; Max-Age=0; Path=/; HttpOnly; SameSite=Lax'],
            [$stale->payload(), $stale->header('Set-Cookie')], 'a finished session: the browser forgets its cookie');

        $signedIn = $this->authenticator()->authenticate(new Request('DELETE', '/v1/sessions/current',
            headers: ['cookie' => SessionCookie::NAME . '=' . $match[1], 'x-csrf-token' => $this->sessions->find($match[1])->session->csrfToken ?? '']));
        $deleted = $controller->deleteCurrent($signedIn);
        $this->assertSame(204, $deleted->status);
        $this->assertSame('dayout_session=; Max-Age=0; Path=/; HttpOnly; SameSite=Lax', $deleted->header('Set-Cookie'));
        $this->assertSame(null, $this->sessions->find($match[1]));
    }

    public function testSecureCookieInProduction(): void
    {
        $this->container->set(Config::class, static fn (): Config => new Config(appEnv: Config::ENV_PROD));
        $created = $this->container->get(SessionController::class)->create(new Request('POST', '/v1/sessions',
            headers: ['content-type' => 'application/json'], rawBody: (string) json_encode(['email' => 'yovanne@isep.fr', 'password' => self::PASSWORD])));
        $cookie = (string) $created->header('Set-Cookie');
        $this->assertSame(1, preg_match('/^__Host-dayout_session=([0-9a-f]{64}); Max-Age=28800; Path=\/; HttpOnly; SameSite=Lax; Secure$/', $cookie, $match), $cookie);

        $authenticator = $this->authenticator();
        $withPrefix = $authenticator->authenticate(self::request('GET', ['cookie' => '__Host-dayout_session=' . $match[1]]));
        $this->assertSame(Ids::of(6), $withPrefix->attribute(RequireAuth::USER_ID));
        $withoutPrefix = $authenticator->authenticate(self::request('GET', ['cookie' => SessionCookie::NAME . '=' . $match[1]]));
        $this->assertSame(null, $withoutPrefix->attribute(RequireAuth::USER_ID), 'a cookie without the prefix may come from a subdomain or plain HTTP');
    }

    public function testAnUnconfirmedStudentGetsANewLinkWithTheirPassword(): void
    {
        $this->pdo->exec("INSERT INTO email_verifications (id, user_id, token_hash, expires_at) VALUES (uuid(100), uuid(14), 'old', '2026-11-24 10:00:00')");
        $links = $this->container->get(VerificationLinkService::class);

        $this->assertSame('INVALID_CREDENTIALS', $this->assertThrows(AuthException::class, fn () => $links->resend(self::login('unverified@devinci.fr', 'Mauvais!2026')))->errorCode);
        $this->assertSame([], $this->mailer->sent, 'no mail without the password');

        $this->assertSame(null, $links->resend(self::login('unverified@devinci.fr'))->demoConfirmationUrl);
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('unverified@devinci.fr', $this->mailer->sent[0]['to']);
        $this->assertStringContains('administrateur', $this->mailer->sent[0]['body'], 'still a pending creator request');
        $hashes = $this->sql('SELECT token_hash FROM email_verifications')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame([SecureToken::hash($this->mailer->lastToken())], $hashes, 'the old link no longer works');

        $this->assertSame('EMAIL_ALREADY_VERIFIED', $this->assertThrows(AuthException::class, fn () => $links->resend(self::login('yovanne@isep.fr')))->errorCode);
    }

    public function testLoginBodyIsNormalisedAndValidated(): void
    {
        $this->assertSame('lina@isep.fr', LoginDto::fromArray(['email' => '  Lina@ISEP.fr ', 'password' => 'x'])->email);
        foreach ([[], ['email' => 'pas-un-email', 'password' => 'x'], ['email' => 'a@isep.fr', 'password' => str_repeat('a', 73)]] as $body) {
            $this->assertThrows(ValidationException::class, fn () => LoginDto::fromArray($body), (string) json_encode($body));
        }
    }
}
