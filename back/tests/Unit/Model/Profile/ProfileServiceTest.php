<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Profile;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Container;
use App\Core\ErrorKind;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Core\Validation\ValidationException;
use App\Model\Profile\AccountDeleteDto;
use App\Model\Profile\CreatorRequestCreateDto;
use App\Model\Profile\EmailChangeCreateDto;
use App\Model\Profile\EmailChangeService;
use App\Model\Profile\PasswordChangeDto;
use App\Model\Profile\ProfileAvatar;
use App\Model\Profile\ProfileException;
use App\Model\Profile\ProfileService;
use App\Model\Profile\ProfileUpdateDto;
use App\Shared\Password;
use PDO;
use PDOStatement;
use RuntimeException;
use Tests\Support\FakeMailer;
use Tests\Support\FixedClock;
use Tests\Support\FixturePdo;
use Tests\Support\Ids;
use Tests\Support\TestContainer;
use Tests\TestCase;
use Tests\Unit\Model\Event\EventCoverTest;

final class ProfileServiceTest extends TestCase
{
    private const PASSWORD = 'Password!2026';
    private const SEED_HASH = '$2b$10$q6RtXwb8LDjOlbqdZ4wARe/aPP0VfqskrSN1ex9ErlQ47C0505IP6';

    private PDO $pdo;
    private FixedClock $clock;
    private FakeMailer $mailer;
    private Container $container;
    private ProfileService $profiles;
    private EmailChangeService $emailChanges;
    private string $avatarDir;

    public function setUp(): void
    {
        $this->pdo = new FixturePdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec('CREATE TABLE schools (id TEXT PRIMARY KEY, name TEXT, short_name TEXT, email_domain TEXT UNIQUE, city TEXT, latitude REAL, longitude REAL, active INTEGER DEFAULT 1)');
        $this->pdo->exec('CREATE TABLE categories (id TEXT PRIMARY KEY, slug TEXT UNIQUE, label TEXT, icon TEXT, active INTEGER DEFAULT 1)');
        $this->pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, email TEXT UNIQUE, password_hash TEXT, first_name TEXT, last_name TEXT,
            role TEXT, creator_status TEXT, email_verified INTEGER, email_verified_at TEXT, banned INTEGER DEFAULT 0, search_radius_km INTEGER DEFAULT 3,
            avatar_url TEXT, school_id TEXT REFERENCES schools(id))');
        $this->pdo->exec('CREATE TABLE user_interests (user_id TEXT REFERENCES users(id) ON DELETE CASCADE, category_id TEXT REFERENCES categories(id),
            created_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (user_id, category_id))');
        $this->pdo->exec('CREATE TABLE creator_profiles (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, display_name TEXT,
            submitted_at TEXT, reviewed_at TEXT, reviewed_by TEXT, review_notes TEXT)');
        $this->pdo->exec('CREATE TABLE user_sessions (id TEXT PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE CASCADE,
            token_hash TEXT UNIQUE, csrf_token TEXT, expires_at TEXT, last_seen_at TEXT)');
        $this->pdo->exec('CREATE TABLE email_changes (user_id TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, new_email TEXT,
            token_hash TEXT UNIQUE, expires_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->pdo->exec("INSERT INTO schools (id, name, short_name, email_domain) VALUES
            (uuid(10), 'Institut superieur d''electronique de Paris', 'ISEP', 'isep.fr'),
            (uuid(11), 'EFREI Paris', 'EFREI', 'efrei.net')");
        $this->pdo->exec("INSERT INTO categories (id, slug, label, active) VALUES
            (uuid(30), 'concert', 'Concert', 1), (uuid(31), 'sport', 'Sport', 1), (uuid(32), 'ancienne', 'Ancienne', 0)");
        $statement = $this->pdo->prepare('INSERT INTO users (id, email, password_hash, first_name, last_name, role, creator_status, email_verified, school_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)') ?: throw new RuntimeException('prepare failed');
        foreach ([
            [1, 'admin@dayout.local', 'Alice', 'Admin', 'admin', 'none', null],
            [2, 'bde@isep.fr', 'BDE', 'Isep', 'creator', 'approved', 10],
            [6, 'yovanne@isep.fr', 'Yovanne', 'Durand', 'participant', 'none', 10],
        ] as [$id, $email, $first, $last, $role, $status, $schoolId]) {
            $statement->execute([Ids::of($id), $email, self::SEED_HASH, $first, $last, $role, $status, $schoolId === null ? null : Ids::of($schoolId)]);
        }
        $this->pdo->exec('INSERT INTO user_interests (user_id, category_id) VALUES (uuid(6), uuid(30))');

        $this->clock = new FixedClock();
        $this->mailer = new FakeMailer();
        $this->container = TestContainer::create(new Connection($this->pdo));
        $this->container->set(Clock::class, fn (): Clock => $this->clock);
        $this->container->set(Mailer::class, fn (): Mailer => $this->mailer);
        $this->container->set(Config::class, static fn (): Config => new Config(frontUrl: 'https://front.dayout.test'));
        $this->avatarDir = sys_get_temp_dir() . '/dayout-avatar-' . bin2hex(random_bytes(4));
        $this->container->set(ProfileAvatar::class, fn (): ProfileAvatar => new ProfileAvatar($this->avatarDir));
        $this->profiles = $this->container->get(ProfileService::class);
        $this->emailChanges = $this->container->get(EmailChangeService::class);
    }

    public function tearDown(): void
    {
        array_map('unlink', glob("$this->avatarDir/*") ?: []);
        @rmdir($this->avatarDir);
    }

    private function sql(string $sql): PDOStatement
    {
        return $this->pdo->query($sql) ?: throw new RuntimeException("Query failed: $sql");
    }

    public function testTheProfileShowsTheAccountItsSchoolAndItsInterests(): void
    {
        $profile = $this->profiles->find(Ids::of(6))->jsonSerialize();

        $this->assertSame(['id', 'firstName', 'lastName', 'email', 'avatarUrl', 'pendingEmail', 'role', 'creatorStatus', 'school', 'interests', 'searchRadiusKm'],
            array_keys($profile));
        $this->assertSame(['Yovanne', 'Durand', 'yovanne@isep.fr', null, 'participant', 'none', ['concert'], 3],
            [$profile['firstName'], $profile['lastName'], $profile['email'], $profile['pendingEmail'], $profile['role'],
                $profile['creatorStatus'], $profile['interests'], $profile['searchRadiusKm']]);
        $this->assertSame(['id' => Ids::of(10), 'name' => "Institut superieur d'electronique de Paris", 'shortName' => 'ISEP'],
            $profile['school']?->jsonSerialize());
        $this->assertSame(null, $this->profiles->find(Ids::of(1))->school, 'an admin has no school');
        $this->assertSame('PROFILE_NOT_FOUND', $this->assertThrows(ProfileException::class, fn () => $this->profiles->find(Ids::of(99)))->errorCode);
    }

    public function testAnUpdateIsSavedAndShownAgain(): void
    {
        $updated = $this->profiles->update(Ids::of(6), ProfileUpdateDto::fromArray(
            ['firstName' => ' Yo ', 'lastName' => 'Martin', 'interests' => ['sport', 'concert', 'sport'], 'searchRadiusKm' => 12]));

        $this->assertSame(['Yo', 'Martin', ['concert', 'sport'], 12],
            [$updated->firstName, $updated->lastName, $updated->interests, $updated->searchRadiusKm]);
        $this->assertSame(['Yo', ['concert', 'sport']], [$this->profiles->find(Ids::of(6))->firstName, $this->profiles->find(Ids::of(6))->interests]);

        $radiusOnly = $this->profiles->update(Ids::of(6), ProfileUpdateDto::fromArray(['searchRadiusKm' => 5]));
        $this->assertSame([5, ['concert', 'sport']], [$radiusOnly->searchRadiusKm, $radiusOnly->interests], 'interests kept when not sent');
    }

    public function testAnUpdateRefusesAnEmptyBodyBadValuesAndUnknownInterests(): void
    {
        foreach ([[], ['email' => 'autre@isep.fr'], ['searchRadiusKm' => 21], ['firstName' => ''], ['interests' => []], ['interests' => 'concert']] as $body) {
            $this->assertThrows(ValidationException::class, fn () => ProfileUpdateDto::fromArray($body), (string) json_encode($body));
        }
        foreach (['inconnue', 'ancienne'] as $slug) {
            $error = $this->assertThrows(ValidationException::class,
                fn () => $this->profiles->update(Ids::of(6), ProfileUpdateDto::fromArray(['interests' => [$slug]])));
            $this->assertArrayHasKey('interests', $error->errors);
        }
        $this->assertSame(['concert'], $this->profiles->find(Ids::of(6))->interests);
    }

    public function testAPhotoIsStoredReplacedAndRemovedWithItsFile(): void
    {
        $png = (string) base64_decode(EventCoverTest::PNG);
        $first = (string) $this->profiles->setAvatar(Ids::of(6), $png)->avatarUrl;
        $this->assertSame(1, preg_match('#^/uploads/avatars/[0-9a-f]{32}\.webp$#', $first), $first);
        $this->assertSame($first, $this->profiles->find(Ids::of(6))->avatarUrl, 'saved and shown again');

        $second = (string) $this->profiles->setAvatar(Ids::of(6), $png)->avatarUrl;
        $this->assertNotSame($first, $second);
        $this->assertSame([basename($second)], array_map('basename', glob("$this->avatarDir/*") ?: []), 'the previous file is deleted');

        $refused = $this->assertThrows(ValidationException::class, fn () => $this->profiles->setAvatar(Ids::of(6), '<?php echo 1; ?>'));
        $this->assertArrayHasKey('avatar', $refused->errors);
        $this->assertSame($second, $this->profiles->find(Ids::of(6))->avatarUrl, 'a refused image keeps the current one');

        $this->assertSame(null, $this->profiles->removeAvatar(Ids::of(6))->avatarUrl);
        $this->assertSame([], glob("$this->avatarDir/*") ?: []);
        $this->assertSame('PROFILE_NOT_FOUND',
            $this->assertThrows(ProfileException::class, fn () => $this->profiles->setAvatar(Ids::of(99), $png))->errorCode);
    }

    public function testThePasswordChangesOnlyWithTheCurrentOneAndClosesEverySession(): void
    {
        $this->pdo->exec("INSERT INTO user_sessions (id, user_id, token_hash, csrf_token, expires_at, last_seen_at) VALUES
            (uuid(50), uuid(6), 'a', 'c', '2026-11-23 18:00:00', '2026-11-23 10:00:00'),
            (uuid(51), uuid(1), 'b', 'c', '2026-11-23 18:00:00', '2026-11-23 10:00:00')");

        $wrong = $this->assertThrows(ValidationException::class, fn () => $this->profiles->changePassword(Ids::of(6),
            PasswordChangeDto::fromArray(['currentPassword' => 'Mauvais!2026', 'newPassword' => 'NouveauMotDePasse1'])));
        $this->assertArrayHasKey('currentPassword', $wrong->errors);

        foreach (['court1A', 'sansmajuscule12', 'SANSCHIFFREAAAA', self::PASSWORD] as $weak) {
            $error = $this->assertThrows(ValidationException::class,
                fn () => PasswordChangeDto::fromArray(['currentPassword' => self::PASSWORD, 'newPassword' => $weak]), $weak);
            $this->assertArrayHasKey('newPassword', $error->errors);
        }

        $this->profiles->changePassword(Ids::of(6), PasswordChangeDto::fromArray(['currentPassword' => self::PASSWORD, 'newPassword' => 'NouveauMotDePasse1']));
        $hash = (string) $this->sql('SELECT password_hash FROM users WHERE id = uuid(6)')->fetchColumn();
        $this->assertTrue(Password::verify('NouveauMotDePasse1', $hash));
        $this->assertSame([Ids::of(1)], $this->sql('SELECT user_id FROM user_sessions')->fetchAll(PDO::FETCH_COLUMN), 'only the other account stays signed in');
    }

    public function testANewEmailIsUsedOnlyOnceConfirmedByTheLinkSentToIt(): void
    {
        foreach (['yovanne@isep.fr', 'yovanne@gmail.com'] as $email) {
            $this->assertThrows(ValidationException::class,
                fn () => $this->emailChanges->request(Ids::of(6), EmailChangeCreateDto::fromArray(['email' => $email, 'currentPassword' => self::PASSWORD])), $email);
        }
        $wrong = $this->assertThrows(ValidationException::class, fn () => $this->emailChanges->request(Ids::of(6),
            EmailChangeCreateDto::fromArray(['email' => 'yovanne@efrei.net', 'currentPassword' => 'Mauvais!2026'])));
        $this->assertArrayHasKey('currentPassword', $wrong->errors, 'the current password is required');
        $this->assertThrows(ValidationException::class,
            fn () => EmailChangeCreateDto::fromArray(['email' => 'yovanne@efrei.net']), 'no password, no change');
        $this->assertSame([], $this->mailer->sent);

        $taken =$this->emailChanges->request(Ids::of(6), EmailChangeCreateDto::fromArray(['email' => 'bde@isep.fr', 'currentPassword' => self::PASSWORD]));
        $this->assertSame(['bde@isep.fr', null], [$taken->pendingEmail, $taken->demoConfirmationUrl], 'a taken address gets the same answer');
        $this->assertSame([], $this->mailer->sent, 'but no link is sent');

        $requested = $this->emailChanges->request(Ids::of(6), EmailChangeCreateDto::fromArray(['email' => ' Yovanne@EFREI.net ', 'currentPassword' => self::PASSWORD]));
        $this->assertSame(['yovanne@efrei.net', null], [$requested->pendingEmail, $requested->demoConfirmationUrl]);
        $this->assertSame('yovanne@efrei.net', $this->mailer->sent[0]['to'], 'the link goes to the new address');
        $this->assertSame(['yovanne@isep.fr', 'yovanne@efrei.net'],
            [$this->profiles->find(Ids::of(6))->email, $this->profiles->find(Ids::of(6))->pendingEmail], 'the current address stays until confirmed');

        $token = $this->mailer->lastToken();
        $this->emailChanges->confirm($token);
        $profile = $this->profiles->find(Ids::of(6));
        $this->assertSame(['yovanne@efrei.net', null], [$profile->email, $profile->pendingEmail]);
        $notice = $this->mailer->sent[1];
        $this->assertSame('yovanne@isep.fr', $notice['to'], 'the previous address is told about the change');
        $this->assertTrue(str_contains($notice['body'], 'yovanne@efrei.net'));

        $used = $this->assertThrows(ProfileException::class, fn () => $this->emailChanges->confirm($token));
        $this->assertSame('EMAIL_CHANGE_TOKEN_INVALID', $used->errorCode, 'a link works once');
        $this->assertSame('EMAIL_CHANGE_TOKEN_INVALID',
            $this->assertThrows(ProfileException::class, fn () => $this->emailChanges->confirm('../x'))->errorCode);
    }

    public function testAnEmailChangeLinkExpiresAfter24HoursAndATakenAddressIsRefusedAtConfirmation(): void
    {
        $this->emailChanges->request(Ids::of(6), EmailChangeCreateDto::fromArray(['email' => 'yovanne@efrei.net', 'currentPassword' => self::PASSWORD]));
        $this->clock->advance('PT25H');
        $expired = $this->assertThrows(ProfileException::class, fn () => $this->emailChanges->confirm($this->mailer->lastToken()));
        $this->assertSame([ErrorKind::Gone, 'EMAIL_CHANGE_TOKEN_EXPIRED'], [$expired->kind, $expired->errorCode]);

        $this->emailChanges->request(Ids::of(6), EmailChangeCreateDto::fromArray(['email' => 'yovanne@efrei.net', 'currentPassword' => self::PASSWORD]));
        $this->pdo->exec("UPDATE users SET email = 'yovanne@efrei.net' WHERE id = uuid(2)");
        $taken = $this->assertThrows(ProfileException::class, fn () => $this->emailChanges->confirm($this->mailer->lastToken()));
        $this->assertSame('EMAIL_TAKEN', $taken->errorCode);
        $this->assertSame('yovanne@isep.fr', $this->profiles->find(Ids::of(6))->email);
    }

    public function testAParticipantAsksForCreatorStatusOnce(): void
    {
        $profile = $this->profiles->requestCreatorStatus(Ids::of(6), CreatorRequestCreateDto::fromArray(['organizationName' => ' Club photo ']));
        $this->assertSame(['participant', 'pending'], [$profile->role->value, $profile->creatorStatus->value]);
        $this->assertSame('Club photo', $this->sql('SELECT display_name FROM creator_profiles WHERE user_id = uuid(6)')->fetchColumn());

        foreach ([6, 2, 1] as $id) {
            $refused = $this->assertThrows(ProfileException::class,
                fn () => $this->profiles->requestCreatorStatus(Ids::of($id), CreatorRequestCreateDto::fromArray(['individual' => true])), "user $id");
            $this->assertSame('CREATOR_REQUEST_NOT_ALLOWED', $refused->errorCode);
        }

        $this->pdo->exec("UPDATE users SET creator_status = 'rejected' WHERE id = uuid(6)");
        $this->profiles->requestCreatorStatus(Ids::of(6), CreatorRequestCreateDto::fromArray(['individual' => true]));
        $this->assertSame('Yovanne D.', $this->sql('SELECT display_name FROM creator_profiles WHERE user_id = uuid(6)')->fetchColumn(),
            'a rejected request can be made again');
        $this->assertThrows(ValidationException::class, fn () => CreatorRequestCreateDto::fromArray([]), 'an organization or individual');
    }

    public function testAnAccountIsDeletedWithItsPasswordExceptAnAdmin(): void
    {
        $admin = $this->assertThrows(ProfileException::class,
            fn () => $this->profiles->delete(Ids::of(1), AccountDeleteDto::fromArray(['password' => self::PASSWORD])));
        $this->assertSame('ADMIN_ACCOUNT', $admin->errorCode);

        $wrong = $this->assertThrows(ValidationException::class,
            fn () => $this->profiles->delete(Ids::of(6), AccountDeleteDto::fromArray(['password' => 'Mauvais!2026'])));
        $this->assertArrayHasKey('password', $wrong->errors);

        $this->profiles->setAvatar(Ids::of(6), (string) base64_decode(EventCoverTest::PNG));
        $this->profiles->delete(Ids::of(6), AccountDeleteDto::fromArray(['password' => self::PASSWORD]));
        $this->assertSame(0, (int) $this->sql('SELECT COUNT(*) FROM users WHERE id = uuid(6)')->fetchColumn());
        $this->assertSame([], glob("$this->avatarDir/*") ?: [], 'the photo is deleted with the account');
        $this->assertSame(0, (int) $this->sql('SELECT COUNT(*) FROM user_interests')->fetchColumn(), 'personal data deleted with the account');
    }
}
