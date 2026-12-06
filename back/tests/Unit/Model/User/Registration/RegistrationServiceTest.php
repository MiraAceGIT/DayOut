<?php
declare(strict_types=1);

namespace Tests\Unit\Model\User\Registration;

use App\Controller\EmailVerificationController;
use App\Controller\UserController;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Container;
use App\Core\ErrorKind;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Core\Request;
use App\Core\Validation\ValidationException;
use App\Model\Category\CategoryService;
use App\Model\School\SchoolService;
use App\Model\User\CreatorStatus;
use App\Model\User\EmailConfirmation\EmailConfirmationException;
use App\Model\User\EmailConfirmation\EmailConfirmationService;
use App\Model\User\Registration\AccountExistsMail;
use App\Model\User\Registration\RegisteredUserDto;
use App\Model\User\Registration\RegistrationService;
use App\Model\User\Registration\UserCreateDto;
use App\Shared\Password;
use PDO;
use PDOStatement;
use RuntimeException;
use Tests\Support\FakeMailer;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\RacingPdo;
use Tests\Support\TestContainer;
use Tests\TestCase;

final class RegistrationServiceTest extends TestCase
{
    private RacingPdo $pdo;
    private FakeMailer $mailer;
    private Container $container;
    private RegistrationService $service;
    private EmailConfirmationService $confirmations;
    private FixedClock $clock;

    public function setUp(): void
    {
        $this->pdo = new RacingPdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->pdo->exec("CREATE TABLE users (id TEXT PRIMARY KEY, email TEXT UNIQUE, email_domain TEXT, password_hash TEXT,
            first_name TEXT, last_name TEXT, school_id TEXT, search_radius_km INTEGER DEFAULT 3, role TEXT DEFAULT 'participant',
            creator_status TEXT DEFAULT 'none', email_verified INTEGER DEFAULT 0, email_verified_at TEXT, banned INTEGER DEFAULT 0)");
        $this->pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT, email_domain TEXT UNIQUE, city TEXT, latitude REAL, longitude REAL, active INTEGER)');
        $this->pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT UNIQUE, label TEXT, icon TEXT, active INTEGER)');
        // Cles etrangeres comme MariaDB : supprimer un compte supprime ses interets, sa demande createur et ses jetons.
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec('CREATE TABLE user_interests (user_id TEXT REFERENCES users(id) ON DELETE CASCADE, category_id TEXT, PRIMARY KEY (user_id, category_id))');
        $this->pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, display_name TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE email_verifications (id TEXT PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE CASCADE, token_hash TEXT UNIQUE,
            expires_at TEXT, used_at TEXT)');
        $this->pdo->exec('CREATE TABLE rate_limit_hits (id TEXT PRIMARY KEY, bucket TEXT, key_hash TEXT, hit_at TEXT)');
        $this->pdo->exec("INSERT INTO schools VALUES (uuid(1), 'ISEP', 'ISEP', 'isep.fr', 'Issy', 48.8243, 2.281, 1), (uuid(2), 'EPITA', 'EPITA', 'epita.fr', NULL, 48.8156, 2.363, 1),
            (uuid(3), 'Fermee', NULL, 'fermee.fr', NULL, NULL, NULL, 0)");
        $this->pdo->exec("INSERT INTO categories VALUES (uuid(1), 'soiree', 'Soiree', NULL, 1), (uuid(2), 'sport', 'Sport', NULL, 1),
            (uuid(3), 'afterwork', 'Afterwork', NULL, 0), (uuid(4), 'culture', 'Culture', NULL, 1)");
        $this->pdo->exec("INSERT INTO users (id, email, email_domain, password_hash, first_name, last_name, school_id, email_verified)
            VALUES (uuid(1), 'deja@isep.fr', 'isep.fr', 'x', 'Deja', 'Inscrit', uuid(1), 1)");

        $this->mailer = new FakeMailer();
        $this->clock = new FixedClock();
        $this->container = $this->containerWith(mailDemo: false);
        $this->service = $this->container->get(RegistrationService::class);
        $this->confirmations = $this->container->get(EmailConfirmationService::class);
    }

    private function containerWith(bool $mailDemo): Container
    {
        $container = TestContainer::create(new Connection($this->pdo));
        $container->set(Mailer::class, fn (): Mailer => $this->mailer);
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $container->set(Config::class, static fn (): Config => new Config(frontUrl: 'https://front.dayout.test', mailDemo: $mailDemo));
        return $container;
    }

    private function register(array $override = []): RegisteredUserDto
    {
        return $this->service->register(UserCreateDto::fromArray(UserCreateDtoTest::body($override)));
    }

    private function sql(string $sql): PDOStatement
    {
        return $this->pdo->query($sql) ?: throw new RuntimeException("Query failed: $sql");
    }

    private function count(string $table): int
    {
        return (int) $this->sql("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    private function idOf(string $email): string
    {
        return (string) $this->sql("SELECT id FROM users WHERE email = '$email'")->fetchColumn();
    }

    public function testRegistersAnUnverifiedParticipantWithInterestsAndAHashedToken(): void
    {
        $user = $this->register(['email' => 'Lina.Martin@ISEP.fr', 'searchRadiusKm' => 7]);
        $id = $this->idOf('lina.martin@isep.fr');

        $this->assertSame(['email' => 'lina.martin@isep.fr', 'firstName' => 'Lina', 'role' => 'participant',
            'creatorStatus' => 'none', 'emailVerified' => false, 'demoConfirmationUrl' => null], $user->jsonSerialize());

        $row = $this->sql("SELECT * FROM users WHERE id = '$id'")->fetch();
        $this->assertSame('lina.martin@isep.fr', $row['email']);
        $this->assertSame('isep.fr', $row['email_domain']);
        $this->assertSame(7, (int) $row['search_radius_km']);
        $this->assertSame(0, (int) $row['email_verified']);
        $this->assertNotSame('SoireeDayOut2026', $row['password_hash']);
        $this->assertTrue(Password::verify('SoireeDayOut2026', $row['password_hash']), 'bcrypt hash of the password');
        $this->assertSame([1, 2], array_map(Ids::numberOf(...), $this->sql("SELECT category_id FROM user_interests WHERE user_id = '$id' ORDER BY category_id")->fetchAll(PDO::FETCH_COLUMN)));
        $this->assertSame(0, $this->count('creator_profiles'));

        $this->assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        $this->assertSame('lina.martin@isep.fr', $mail['to']);
        $token = $this->mailer->lastToken();
        $this->assertStringContains("https://front.dayout.test/confirm-email#token=$token", $mail['body'], 'token in the fragment, never sent to a server');
        $verification = $this->sql('SELECT * FROM email_verifications')->fetch();
        $this->assertSame(hash('sha256', $token), $verification['token_hash'], 'only the hash is stored');
        $this->assertSame($id, $verification['user_id']);
        $this->assertSame('2026-11-24 10:00:00', $verification['expires_at'], 'expires 24 h after the registration');
    }

    public function testCreatorStaysParticipantWithAPendingRequest(): void
    {
        $club = $this->register(['profile' => 'creator', 'organizationName' => 'BDE ISEP']);
        $this->assertSame('participant', $club->role->value);
        $this->assertSame(CreatorStatus::Pending, $club->creatorStatus);
        $this->assertStringContains('administrateur', $this->mailer->sent[0]['body']);

        $solo = $this->register(['profile' => 'creator', 'individual' => true, 'email' => 'eve.durand@epita.fr', 'schoolId' => Ids::of(2),
            'firstName' => 'Eve', 'lastName' => 'durand']);
        $profiles = $this->sql('SELECT user_id, display_name FROM creator_profiles ORDER BY user_id')->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertSame([$this->idOf($club->email) => 'BDE ISEP', $this->idOf($solo->email) => 'Eve D.'], array_map('strval', $profiles));
        $this->assertSame(['pending', 'participant'], array_values($this->sql("SELECT creator_status, role FROM users WHERE email = '$solo->email'")->fetch()));
    }

    public function testRejectsDomainsOutsideTheSchoolsOrNotMatchingTheChosenSchool(): void
    {
        foreach ([
            [['email' => 'lina@gmail.com'], 'email'],
            [['email' => 'lina@fermee.fr', 'schoolId' => Ids::of(3)], 'schoolId'],
            [['email' => 'lina@fermee.fr'], 'email'],
            [['email' => 'lina@epita.fr'], 'email'],
            [['schoolId' => Ids::of(99)], 'schoolId'],
            [['interests' => ['soiree', 'inconnue']], 'interests'],
            [['interests' => ['afterwork']], 'interests'],
        ] as [$input, $field]) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->register($input), json_encode($input) ?: '');
            $this->assertSame([$field], array_keys($error->errors), json_encode($input) ?: '');
        }
        $this->assertSame(1, $this->count('users'));
        $this->assertSame([], $this->mailer->sent);
    }

    public function testAnEmailAlreadyUsedLooksRegisteredButOnlyWarnsItsOwner(): void
    {
        $taken = $this->register(['email' => ' DEJA@isep.fr', 'profile' => 'creator', 'organizationName' => 'BDE']);
        $bot = $this->register(['email' => 'deja@isep.fr', 'profile' => 'creator', 'organizationName' => 'BDE', 'website' => 'x']);
        $this->assertSame($bot->jsonSerialize(), $taken->jsonSerialize(), 'same answer as a bot, built from the form only');
        $this->assertSame(['email' => 'deja@isep.fr', 'firstName' => 'Lina', 'role' => 'participant', 'creatorStatus' => 'pending',
            'emailVerified' => false, 'demoConfirmationUrl' => null], $taken->jsonSerialize());

        $this->assertSame([1, 0, 0], [$this->count('users'), $this->count('email_verifications'), $this->count('creator_profiles')]);
        $this->assertSame([['deja@isep.fr', AccountExistsMail::SUBJECT]],
            array_map(static fn (array $m): array => [$m['to'], $m['subject']], $this->mailer->sent));
        $body = $this->mailer->sent[0]['body'];
        $this->assertStringContains('https://front.dayout.test', $body);
        $this->assertStringNotContains('Lina', $body, 'nothing typed in the form reaches the mailbox');
        $this->assertStringNotContains('token=', $body);
    }

    public function testTheAccountExistsMailIsSentAtMostOncePerHour(): void
    {
        $this->register(['email' => 'deja@isep.fr']);
        $this->register(['email' => 'deja@isep.fr']);
        $this->assertCount(1, $this->mailer->sent, 'second attempt within the hour: same answer, no new mail');

        $this->clock->advance('PT1H');
        $this->register(['email' => 'deja@isep.fr']);
        $this->assertCount(2, $this->mailer->sent);
        $this->assertStringNotContains('deja@isep.fr', implode(',', $this->sql('SELECT key_hash FROM rate_limit_hits')->fetchAll(PDO::FETCH_COLUMN)), 'address hashed');
    }

    public function testUnconfirmedAccountWithAValidLinkKeepsItsEmail(): void
    {
        $first = $this->register();
        $token = $this->mailer->lastToken();
        $second = $this->register(['firstName' => 'Autre']);
        $this->assertSame(array_keys($first->jsonSerialize()), array_keys($second->jsonSerialize()));
        $this->assertSame(['lina.martin@isep.fr', 'Autre'], [$second->email, $second->firstName], 'echoes the form, like a new account');
        $this->assertSame([2, 1], [$this->count('users'), $this->count('email_verifications')], 'nothing replaced');
        $this->assertSame(['Lina'], $this->sql("SELECT first_name FROM users WHERE email = 'lina.martin@isep.fr'")->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame(AccountExistsMail::SUBJECT, $this->mailer->sent[1]['subject']);
        $this->assertSame('none', $this->confirmations->confirm($token)->creatorStatus->value, 'the first link still works');
    }

    public function testUnconfirmedAccountWhoseLinkExpiredIsReplaced(): void
    {
        $this->register(['profile' => 'creator', 'organizationName' => 'BDE ISEP']);
        $oldToken = $this->mailer->lastToken();
        $this->clock->advance('PT24H');

        // SQLite peut reprendre l'id supprime (MariaDB non) : on verifie les lignes, pas l'id.
        $new = $this->register(['firstName' => 'Lina', 'interests' => ['sport']]);
        $this->assertSame(CreatorStatus::None, $new->creatorStatus);
        $this->assertSame(['none'], $this->sql("SELECT creator_status FROM users WHERE email = 'lina.martin@isep.fr'")->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame(2, $this->count('users'));
        foreach (['user_interests' => 1, 'creator_profiles' => 0, 'email_verifications' => 1] as $table => $count) {
            $this->assertSame($count, $this->count($table), "$table : the old account's rows are gone");
        }
        $this->assertNotSame($oldToken, $this->mailer->lastToken(), 'a new link is sent');
        $this->assertSame('VERIFICATION_TOKEN_INVALID', $this->assertThrows(EmailConfirmationException::class,
            fn () => $this->confirmations->confirm($oldToken))->errorCode);
        $this->assertSame('none', $this->confirmations->confirm($this->mailer->lastToken())->creatorStatus->value);
    }

    public function testLinksExpiredForMoreThanAWeekArePurgedOnTheNextSending(): void
    {
        $this->register();
        $this->clock->advance('P9D');
        $this->register(['email' => 'eve@epita.fr', 'schoolId' => Ids::of(2)]);
        $this->assertSame(1, $this->count('email_verifications'), 'the 9-day-old link is gone, the new one stays');

        $this->clock->advance('PT1H');
        $this->register(['email' => 'tom@epita.fr', 'schoolId' => Ids::of(2)]);
        $this->assertSame(2, $this->count('email_verifications'), 'a link expired for less than a week is kept');
    }

    /** Deux onglets ou deux clics : l'autre inscription arrive entre nos verifications et notre ecriture. */
    public function testASimultaneousRegistrationWithTheSameEmailGetsTheSameAnswer(): void
    {
        $this->pdo->beforeNextTransaction = "INSERT INTO users (id, email, email_domain, password_hash, first_name, last_name, school_id)
            VALUES (uuid(50), 'lina.martin@isep.fr', 'isep.fr', 'x', 'Lina', 'Martin', uuid(1))";
        $this->assertSame('lina.martin@isep.fr', $this->register()->email);
        $this->assertSame(2, $this->count('users'), 'only the other registration is kept');
        $this->assertSame([AccountExistsMail::SUBJECT], array_column($this->mailer->sent, 'subject'));
    }

    public function testAFilledBotTrapLooksAcceptedButCreatesNothing(): void
    {
        $user = $this->register(['website' => 'https://spam.example', 'email' => 'deja@isep.fr']);
        $this->assertSame(['deja@isep.fr', false], [$user->email, $user->emailVerified],
            'same answer as a real registration, even for an address already taken');
        $this->assertSame([1, 0, []], [$this->count('users'), $this->count('email_verifications'), $this->mailer->sent]);
    }

    public function testNothingIsKeptWhenTheMailCannotBeSent(): void
    {
        $this->mailer->fail = true;
        $this->assertThrows(RuntimeException::class, fn () => $this->register(['profile' => 'creator', 'organizationName' => 'BDE']));
        foreach (['users' => 1, 'user_interests' => 0, 'creator_profiles' => 0, 'email_verifications' => 0] as $table => $count) {
            $this->assertSame($count, $this->count($table), $table);
        }
        $this->mailer->fail = false;
        $this->assertSame('lina.martin@isep.fr', $this->register()->email, 'the student can try again');
    }

    public function testDemoModeReturnsTheConfirmationLink(): void
    {
        $user = $this->containerWith(mailDemo: true)->get(RegistrationService::class)
            ->register(UserCreateDto::fromArray(UserCreateDtoTest::body()));
        $this->assertSame('https://front.dayout.test/confirm-email#token=' . $this->mailer->lastToken(), $user->demoConfirmationUrl);
    }

    public function testConfirmationActivatesTheAccountOnce(): void
    {
        $user = $this->register(['profile' => 'creator', 'organizationName' => 'BDE ISEP']);
        $token = $this->mailer->lastToken();

        $this->assertSame(['emailVerified' => true, 'creatorStatus' => 'pending'], $this->confirmations->confirm($token)->jsonSerialize());
        $row = $this->sql("SELECT email_verified, email_verified_at, creator_status FROM users WHERE email = '$user->email'")->fetch();
        $this->assertSame(1, (int) $row['email_verified']);
        $this->assertTrue($row['email_verified_at'] !== null);
        $this->assertSame('pending', $row['creator_status'], 'the creator request still waits for an admin');
        $this->assertTrue($this->sql('SELECT used_at FROM email_verifications')->fetchColumn() !== null);

        $error = $this->assertThrows(EmailConfirmationException::class, fn () => $this->confirmations->confirm($token));
        $this->assertSame('VERIFICATION_TOKEN_USED', $error->errorCode);
    }

    public function testParticipantConfirmationReturnsNoCreatorRequest(): void
    {
        $this->register();
        $this->assertSame('none', $this->confirmations->confirm($this->mailer->lastToken())->creatorStatus->value);
    }

    public function testExpiredUnknownAndMalformedTokensAreRejected(): void
    {
        $user = $this->register();
        $token = $this->mailer->lastToken();
        $this->clock->advance('PT24H');
        $error = $this->assertThrows(EmailConfirmationException::class, fn () => $this->confirmations->confirm($token));
        $this->assertSame(['VERIFICATION_TOKEN_EXPIRED', ErrorKind::Gone], [$error->errorCode, $error->kind], 'gone for good, like a used link');
        $this->assertSame(0, (int) $this->sql("SELECT email_verified FROM users WHERE email = '$user->email'")->fetchColumn());

        foreach ([str_repeat('a', 64), strtoupper($token), substr($token, 1), $token . 'a', '', "$token\n"] as $bad) {
            $error = $this->assertThrows(EmailConfirmationException::class, fn () => $this->confirmations->confirm($bad));
            $this->assertSame('VERIFICATION_TOKEN_INVALID', $error->errorCode);
        }
    }

    public function testMalformedTokenIsRejectedBeforeTheDatabase(): void
    {
        $container = TestContainer::create(TestContainer::noDatabase());
        $container->set(Mailer::class, fn (): Mailer => $this->mailer);
        $container->set(Clock::class, fn (): Clock => $this->clock);
        $error = $this->assertThrows(EmailConfirmationException::class, fn () => $container->get(EmailConfirmationService::class)->confirm('../../etc'));
        $this->assertSame('VERIFICATION_TOKEN_INVALID', $error->errorCode);
    }

    public function testControllersAnswer201Then200(): void
    {
        $create = $this->container->get(UserController::class)->create(new Request('POST', '/users',
            headers: ['content-type' => 'application/json'], rawBody: (string) json_encode(UserCreateDtoTest::body())));
        $this->assertSame(201, $create->status);
        $this->assertSame('lina.martin@isep.fr', self::payload($create)['data']->email);

        $confirm = $this->container->get(EmailVerificationController::class)->create(new Request('POST', '/email-verifications',
            headers: ['content-type' => 'application/json'], rawBody: (string) json_encode(['token' => $this->mailer->lastToken()])));
        $this->assertSame(200, $confirm->status);
        $this->assertTrue(self::payload($confirm)['data']->emailVerified);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->container->get(EmailVerificationController::class)
            ->create(new Request('POST', '/email-verifications', headers: ['content-type' => 'application/json'], rawBody: '{}')));
        $this->assertSame(['token'], array_keys($error->errors));
    }

    public function testListsActiveSchoolsAndCategoriesByName(): void
    {
        $schools = array_map(static fn ($s): array => $s->jsonSerialize(), $this->container->get(SchoolService::class)->findActive());
        $this->assertSame(['EPITA', 'ISEP'], array_column($schools, 'name'));
        $this->assertSame(['id' => Ids::of(1), 'name' => 'ISEP', 'shortName' => 'ISEP', 'emailDomain' => 'isep.fr', 'city' => 'Issy', 'latitude' => 48.8243, 'longitude' => 2.281], $schools[1]);

        $categories = array_map(static fn ($c): array => $c->jsonSerialize(), $this->container->get(CategoryService::class)->findActive());
        $this->assertSame(['culture', 'soiree', 'sport'], array_column($categories, 'slug'));
    }
}
