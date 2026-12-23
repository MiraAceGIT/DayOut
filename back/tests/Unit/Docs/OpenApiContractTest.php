<?php
declare(strict_types=1);

namespace Tests\Unit\Docs;

use App\Core\Router;
use App\Docs\OpenApiSpec;
use App\Model\Category\CategoryDto;
use App\Model\Common\MoneyDto;
use App\Model\Common\PageDto;
use App\Model\Common\PageRequest;
use App\Model\Contact\ContactMessageCreateDto;
use App\Model\Contact\ContactMessageDto;
use App\Model\Contact\ContactMessageFindQuery;
use App\Model\Contact\ContactMessageUpdateDto;
use App\Model\Contact\ContactReceiptDto;
use App\Model\Contact\ContactSubject;
use App\Model\Creator\CreatorDto;
use App\Model\Creator\CreatorFindQuery;
use App\Model\Event\EventCreateDto;
use App\Model\Event\EventFindQuery;
use App\Model\Event\EventMapper;
use App\Model\Event\EventSchoolDto;
use App\Model\Event\EventUpdateDto;
use App\Model\EventRegistration\EventRegistrantsDto;
use App\Model\EventRegistration\EventRegistrationMapper;
use App\Model\EventRegistration\EventRegistrationRecord;
use App\Model\EventRegistration\EventRegistrationStatus;
use App\Model\EventRegistration\RegistrantDto;
use App\Model\Faq\FaqCreateDto;
use App\Model\Faq\FaqDto;
use App\Model\Faq\FaqFindQuery;
use App\Model\Faq\FaqUpdateDto;
use App\Model\Legal\LegalDto;
use App\Model\Legal\LegalUpdateDto;
use App\Model\Planning\LegStatus;
use App\Model\Planning\PlanningCreateDto;
use App\Model\Planning\PlanningDto;
use App\Model\Planning\PlanningFindQuery;
use App\Model\Planning\PlanningLegDto;
use App\Model\Admin\AbsenceCorrectionDto;
use App\Model\Admin\AdminUserDto;
use App\Model\EventRegistration\Reliability\AbsenceDto;
use App\Model\EventRegistration\Reliability\AdminReliabilityDto;
use App\Model\EventRegistration\Reliability\MyReliabilityDto;
use App\Model\EventRegistration\Reliability\ReliabilityLevel;
use App\Model\Planning\PlanningSummaryDto;
use App\Model\Planning\PlanningUpdateDto;
use App\Model\Route\TravelMode;
use App\Model\Route\TravelTime\TravelSource;
use App\Model\Route\TravelTime\TravelTime;
use App\Model\School\SchoolDto;
use App\Model\Session\LoginDto;
use App\Model\Session\SessionDto;
use App\Model\Session\SessionUserDto;
use App\Model\Session\VerificationLinkDto;
use App\Model\User\CreatorStatus;
use App\Model\User\EmailConfirmation\EmailVerificationDto;
use App\Model\User\Registration\RegisteredUserDto;
use App\Model\User\Registration\UserCreateDto;
use App\Model\User\Role;
use App\Model\Weather\WeatherDayDto;
use App\Model\Weather\WeatherDto;
use App\Model\Weather\WeatherHourDto;
use App\Model\Weather\WeatherStatus;
use App\Shared\Uuid7;
use DateTimeImmutable;
use ReflectionProperty;
use Tests\Support\AppRouter;
use Tests\Support\Ids;
use Tests\TestCase;
use Tests\Unit\Model\Event\EventMapperTest;

final class OpenApiContractTest extends TestCase
{
    private const DOC_ROUTES = ['/docs', '/openapi.json'];

    private const SPEC_DIR = APP_ROOT . '/docs/openapi';

    private function spec(): array
    {
        return OpenApiSpec::load(self::SPEC_DIR);
    }

    public function testEachRoutesFileHasItsOwnSpecFile(): void
    {
        foreach (glob(APP_ROOT . '/routes/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            if (!in_array($name, ['api', 'docs'], true)) {
                $this->assertTrue(is_file(self::SPEC_DIR . "/$name.yaml"), "routes/$name.php has no docs/openapi/$name.yaml");
            }
        }
    }

    /** @return list<array{method: string, regex: string}> */
    private function routes(): array
    {
        return (new ReflectionProperty(Router::class, 'routes'))->getValue(AppRouter::load());
    }

    private static function sample(string $path): string
    {
        return (string) preg_replace('#\{[^}]+\}#', Ids::of(1), $path);
    }

    public function testEveryRouteIsDocumentedAndEveryDocumentedRouteExists(): void
    {
        $operations = [];
        foreach ($this->spec()['paths'] as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $operations[] = [strtoupper((string) $method), self::sample($path), "$method $path"];
            }
        }

        foreach ($this->routes() as $route) {
            $documented = array_filter(
                $operations,
                static fn (array $op): bool => $op[0] === $route['method'] && preg_match($route['regex'], $op[1]) === 1
            );
            $isDocRoute = array_filter(self::DOC_ROUTES, static fn (string $p): bool => preg_match($route['regex'], $p) === 1);
            $this->assertTrue($documented !== [] || $isDocRoute !== [], "{$route['method']} {$route['regex']} missing from openapi.json");
        }

        foreach ($operations as [$method, $sample, $label]) {
            $exists = array_filter(
                $this->routes(),
                static fn (array $r): bool => $r['method'] === $method && preg_match($r['regex'], $sample) === 1
            );
            $this->assertTrue($exists !== [], "$label documented but not routed");
        }
    }

    public function testEventSchemaMatchesEventDto(): void
    {
        $schema = $this->spec()['components']['schemas']['Event'];
        $dtoKeys = array_keys(EventMapper::toDto(EventMapperTest::eventRow(), EventMapperTest::creator(), [])->jsonSerialize());

        $this->assertSame($dtoKeys, array_keys($schema['properties']), 'properties, in DTO order');
        $this->assertSame($dtoKeys, $schema['required'], 'every field is always present (null allowed)');
    }

    public function testCategorySchemaMatchesCategoryDto(): void
    {
        $schema = $this->spec()['components']['schemas']['Category'];

        $this->assertSame(array_keys((new CategoryDto('s', 'l'))->jsonSerialize()), array_keys($schema['properties']));
    }

    public function testPageSchemasMatchPageDto(): void
    {
        $keys = array_keys(PageDto::of([], new PageRequest(), 0)->jsonSerialize());
        foreach (['EventPage' => 'Event', 'CreatorPage' => 'Creator', 'FaqPage' => 'Faq'] as $page => $item) {
            $schema = $this->spec()['components']['schemas'][$page];
            $this->assertSame($keys, array_keys($schema['properties']), $page);
            $this->assertSame($keys, $schema['required'], $page);
            $this->assertSame("#/components/schemas/$item", $schema['properties']['items']['items']['$ref'], $page);
        }
    }

    public function testCreatorSchemaMatchesPublicDto(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $keys = array_keys((new CreatorDto(Uuid7::generate(), 'Garage', null, null, null))->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['Creator']['properties']));
        $this->assertSame($keys, $schemas['Creator']['required']);
        $this->assertSame('#/components/schemas/Creator', $schemas['Event']['properties']['creator']['$ref']);
        $this->assertArrayNotHasKey('EventDetail', $schemas, 'merged into Event');
    }

    public function testEventSchoolSchemaMatchesItsDto(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $keys = array_keys((new EventSchoolDto(Uuid7::generate(), 'ISEP'))->jsonSerialize());

        $this->assertSame($keys, array_keys($schemas['EventSchool']['properties']));
        $this->assertSame($keys, $schemas['EventSchool']['required']);
        $this->assertSame(
            [['$ref' => '#/components/schemas/EventSchool'], ['type' => 'null']],
            $schemas['Event']['properties']['schoolRestricted']['oneOf'],
        );
    }

    public function testWriteBodiesMatchTheirDtoRules(): void
    {
        $schemas = $this->spec()['components']['schemas'];

        $this->assertSame(array_keys(EventCreateDto::RULES), array_keys($schemas['EventCreate']['properties']));
        $required = array_keys(array_filter(EventCreateDto::RULES, static fn (string $r): bool => str_starts_with($r, 'required')));
        $this->assertSame($required, $schemas['EventCreate']['required']);
        $this->assertSame(array_keys(EventUpdateDto::rules()), array_keys($schemas['EventUpdate']['properties']));
        $this->assertArrayNotHasKey('required', $schemas['EventUpdate']);
    }

    public function testFaqSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $keys = array_keys((new FaqDto(Uuid7::generate(), 'Q', 'R', 0, true))->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['Faq']['properties']));
        $this->assertSame($keys, $schemas['Faq']['required']);
        $this->assertSame(array_keys(FaqCreateDto::RULES), array_keys($schemas['FaqCreate']['properties']));
        $this->assertSame(['question', 'answer'], $schemas['FaqCreate']['required']);
        $this->assertSame(array_keys(FaqUpdateDto::rules()), array_keys($schemas['FaqUpdate']['properties']));
        $this->assertArrayNotHasKey('required', $schemas['FaqUpdate']);
    }

    public function testLegalSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $keys = array_keys((new LegalDto('cgu', 'CGU', '# CGU', '2026-12-01T00:00:00+00:00'))->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['LegalPage']['properties']));
        $this->assertSame($keys, $schemas['LegalPage']['required']);
        $this->assertSame(array_keys(LegalUpdateDto::RULES), array_keys($schemas['LegalUpdate']['properties']));
        $this->assertArrayNotHasKey('required', $schemas['LegalUpdate']);
    }

    public function testContactSchemasMatchTheirDtosAndRoutes(): void
    {
        $spec = $this->spec();
        $schemas = $spec['components']['schemas'];
        $message = new ContactMessageDto(Uuid7::generate(), 'N', 'n@isep.fr', ContactSubject::Other, 'M', false, null, '2026-12-14T09:00:00+00:00');
        $keys = array_keys($message->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['ContactMessage']['properties']));
        $this->assertSame($keys, $schemas['ContactMessage']['required']);
        $receipt = array_keys((new ContactReceiptDto('N', 'n@isep.fr', ContactSubject::Other))->jsonSerialize());
        $this->assertSame($receipt, array_keys($schemas['ContactReceipt']['properties']));
        $this->assertSame($receipt, $schemas['ContactReceipt']['required']);

        $create = $schemas['ContactMessageCreate'];
        $this->assertSame(array_keys(ContactMessageCreateDto::RULES), array_keys($create['properties']));
        $this->assertSame(['name', 'email', 'subject', 'message'], $create['required']);
        $this->assertSame(ContactMessageCreateDto::NAME_MAX, $create['properties']['name']['maxLength']);
        $this->assertSame([ContactMessageCreateDto::MESSAGE_MIN, ContactMessageCreateDto::MESSAGE_MAX],
            [$create['properties']['message']['minLength'], $create['properties']['message']['maxLength']]);
        $this->assertSame(array_column(ContactSubject::cases(), 'value'), $schemas['ContactSubject']['enum']);
        $this->assertSame(array_keys(ContactMessageUpdateDto::RULES), array_keys($schemas['ContactMessageUpdate']['properties']));

        $page = $schemas['ContactMessagePage'];
        $this->assertSame(array_keys(PageDto::of([], new PageRequest(), 0)->jsonSerialize()), $page['required']);
        $this->assertSame('#/components/schemas/ContactMessage', $page['properties']['items']['items']['$ref']);

        $paths = $spec['paths'];
        $this->assertSame([], $paths['/v1/contact-messages']['post']['security']);
        foreach ([['/v1/admin/contact-messages', 'get'], ['/v1/admin/contact-messages/{id}', 'get'],
            ['/v1/admin/contact-messages/{id}', 'patch']] as [$path, $method]) {
            $this->assertSame([['bearerAuth' => []]], $paths[$path][$method]['security'], "$method $path");
            $this->assertArrayHasKey('401', $paths[$path][$method]['responses'], "$method $path");
        }
        $documented = array_map(static fn (array $p): string => $p['name'], $paths['/v1/admin/contact-messages']['get']['parameters']);
        $this->assertSame(array_keys(ContactMessageFindQuery::rules()), $documented);
    }

    public function testRegistrationSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];

        $this->assertSame(array_keys(UserCreateDto::RULES), array_keys($schemas['UserCreate']['properties']));
        $required = array_keys(array_filter(UserCreateDto::RULES, static fn (string $r): bool => str_starts_with($r, 'required')));
        $this->assertSame($required, $schemas['UserCreate']['required']);

        $registered = array_keys((new RegisteredUserDto('a@isep.fr', 'A', Role::Participant, CreatorStatus::None, false))->jsonSerialize());
        $this->assertSame($registered, array_keys($schemas['RegisteredUser']['properties']));
        $this->assertArrayNotHasKey('id', $schemas['RegisteredUser']['properties'], 'no id: same answer for a new account, a taken email and a bot');
        $this->assertArrayNotHasKey('409', $this->spec()['paths']['/v1/users']['post']['responses'], 'a taken email is not revealed');
        $this->assertSame($registered, $schemas['RegisteredUser']['required'], 'demoConfirmationUrl always present (null allowed)');

        $verification = array_keys((new EmailVerificationDto(true, CreatorStatus::None))->jsonSerialize());
        $this->assertSame($verification, array_keys($schemas['EmailVerification']['properties']));
        $this->assertSame($verification, $schemas['EmailVerification']['required']);

        $school = array_keys((new SchoolDto(Uuid7::generate(), 'ISEP', null, 'isep.fr', null))->jsonSerialize());
        $this->assertSame($school, array_keys($schemas['School']['properties']));
        $this->assertSame($school, $schemas['School']['required']);
    }

    public function testSessionSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];

        $this->assertSame(array_keys(LoginDto::RULES), array_keys($schemas['LoginCreate']['properties']));
        $this->assertSame(array_keys(LoginDto::RULES), $schemas['LoginCreate']['required']);

        $user = new SessionUserDto(Uuid7::generate(), 'Alice', Role::Admin, CreatorStatus::None);
        $this->assertSame(array_keys($user->jsonSerialize()), array_keys($schemas['SessionUser']['properties']));
        $this->assertSame(array_keys($user->jsonSerialize()), $schemas['SessionUser']['required']);
        $session = array_keys((new SessionDto($user, 'csrf', '2026-12-03T10:00:00+00:00'))->jsonSerialize());
        $this->assertSame($session, array_keys($schemas['Session']['properties']));
        $this->assertSame($session, $schemas['Session']['required']);

        $link = array_keys((new VerificationLinkDto(null))->jsonSerialize());
        $this->assertSame($link, array_keys($schemas['VerificationLink']['properties']));
    }

    public function testEventRegistrationSchemaMatchesItsDto(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $dto = EventRegistrationMapper::toDto(
            new EventRegistrationRecord(Ids::of(7), Ids::of(1), Ids::of(9), EventRegistrationStatus::Registered, '2030-01-01T00:00:00+00:00'),
            EventMapper::toDto(EventMapperTest::eventRow(), EventMapperTest::creator(), []),
        );
        $dtoKeys = array_keys($dto->jsonSerialize());

        $this->assertSame($dtoKeys, array_keys($schemas['EventRegistration']['properties']), 'properties, in DTO order');
        $this->assertSame($dtoKeys, $schemas['EventRegistration']['required'], 'every field is always present');
        $this->assertSame(['$ref' => '#/components/schemas/Event'], $schemas['EventRegistration']['properties']['event']);
        $this->assertSame(['$ref' => '#/components/schemas/EventRegistration'], $schemas['EventRegistrationList']['properties']['items']['items']);
    }

    public function testEventRegistrantsSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $registrant = EventRegistrationMapper::toRegistrantDto(['id' => Ids::of(7), 'first_name' => 'Ada', 'last_name' => 'Lovelace',
            'school_name' => null, 'status' => 'attended', 'registered_at' => '2030-01-01T00:00:00+00:00'], true,
            ['level' => ReliabilityLevel::Reliable, 'score' => 62]);
        $keys = array_keys($registrant->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['Registrant']['properties']), 'properties, in DTO order');
        $this->assertSame($keys, $schemas['Registrant']['required'], 'every field is always present');
        $this->assertSame($schemas['Registrant']['properties']['presence']['enum'], [RegistrantDto::PRESENT, RegistrantDto::ABSENT, null]);
        $this->assertSame($schemas['Registrant']['properties']['reliabilityLevel']['enum'],
            [...array_map(static fn (ReliabilityLevel $level): string => $level->value, ReliabilityLevel::cases()), null]);
        $this->assertSame(['reliable', 62], [$registrant->reliabilityLevel, $registrant->reliabilityScore]);

        $list = new EventRegistrantsDto(EventMapper::toDto(EventMapperTest::eventRow(), EventMapperTest::creator(), []), true, [$registrant]);
        $this->assertSame(array_keys($list->jsonSerialize()), $schemas['EventRegistrants']['required']);
        $this->assertSame(['$ref' => '#/components/schemas/Event'], $schemas['EventRegistrants']['properties']['event']);
        $this->assertSame(['$ref' => '#/components/schemas/Registrant'], $schemas['EventRegistrants']['properties']['items']['items']);
    }

    public function testPlanningSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $travel = new TravelTime(TravelMode::Transit, 60, 100, TravelSource::Estimate);
        $leg = new PlanningLegDto(Uuid7::generate(), Uuid7::generate(), 600, $travel, LegStatus::Ok);
        $dtos = [
            'PlanningSummary' => new PlanningSummaryDto(Uuid7::generate(), 'Samedi', '2027-01-16', TravelMode::Transit, 0),
            'Planning'        => new PlanningDto(Uuid7::generate(), 'Samedi', '2027-01-16', TravelMode::Transit, [], []),
            'PlanningLeg'     => $leg,
            'TravelTime'      => $travel,
        ];
        foreach ($dtos as $name => $dto) {
            $keys = array_keys($dto->jsonSerialize());
            $this->assertSame($keys, array_keys($schemas[$name]['properties']), $name);
            $this->assertSame($keys, $schemas[$name]['required'], $name);
        }
        $this->assertSame(array_column(LegStatus::cases(), 'value'), $schemas['PlanningLeg']['properties']['status']['enum']);
        $this->assertSame(array_column(TravelSource::cases(), 'value'), $schemas['TravelTime']['properties']['source']['enum']);

        $this->assertSame(array_keys(PlanningCreateDto::rules()), array_keys($schemas['PlanningCreate']['properties']));
        $this->assertSame(['name', 'day'], $schemas['PlanningCreate']['required']);
        $this->assertSame(array_keys(PlanningUpdateDto::rules()), array_keys($schemas['PlanningUpdate']['properties']));
        $this->assertArrayNotHasKey('required', $schemas['PlanningUpdate']);
    }

    public function testWeatherSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $hour = new WeatherHourDto(new DateTimeImmutable('2030-01-10T17:00:00+00:00'), 61, 6, 70);
        $day = new WeatherDayDto('2030-01-10', true, null, 61, 3, 9, 70, 24, true, [$hour]);
        $weather = new WeatherDto(WeatherStatus::Forecast, true, null, [$day]);

        foreach (['Weather' => $weather, 'WeatherDay' => $day, 'WeatherHour' => $hour] as $name => $dto) {
            $keys = array_keys($dto->jsonSerialize());
            $this->assertSame($keys, array_keys($schemas[$name]['properties']), "$name: properties, in DTO order");
            $this->assertSame($keys, $schemas[$name]['required'], "$name: every field is always present");
        }
        $this->assertSame(array_column(WeatherStatus::cases(), 'value'), $schemas['Weather']['properties']['status']['enum']);
    }

    public function testReliabilitySchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];
        $absence = new AbsenceDto(Ids::of(1), Ids::of(2), 'Soiree', '2030-01-10T18:00:00+00:00', -15, 'Malade', '2030-01-11T09:00:00+00:00');
        $dtos = [
            'MyReliability' => new MyReliabilityDto(ReliabilityLevel::Newcomer, 60, null),
            'AdminReliability' => new AdminReliabilityDto(45, ReliabilityLevel::Irregular, null, [$absence]),
            'Absence' => $absence,
            'AdminUser' => new AdminUserDto(Ids::of(3), 'Alice', 'Martin', 'alice@isep.fr', 'ISEP', 'participant', false,
                '2030-01-01T00:00:00+00:00', 60, ReliabilityLevel::Newcomer),
        ];
        foreach ($dtos as $name => $dto) {
            $keys = array_keys($dto->jsonSerialize());
            $this->assertSame($keys, array_keys($schemas[$name]['properties']), "$name: properties, in DTO order");
            $this->assertSame($keys, $schemas[$name]['required'], "$name: every field is always present");
        }
        $levels = array_column(ReliabilityLevel::cases(), 'value');
        $this->assertSame($levels, $schemas['ReliabilityLevel']['enum']);
        $this->assertSame($levels, $schemas['MyReliability']['properties']['level']['enum']);
        $this->assertSame(array_keys(AbsenceCorrectionDto::RULES), array_keys($schemas['AbsenceCorrection']['properties']));
        $this->assertSame(array_keys(AbsenceCorrectionDto::RULES), $schemas['AbsenceCorrection']['required']);
    }

    public function testEveryPlanningOperationRequiresTheBearerToken(): void
    {
        foreach ($this->spec()['paths'] as $path => $operations) {
            if (!str_starts_with((string) $path, '/v1/plannings')) {
                continue;
            }
            foreach ($operations as $method => $operation) {
                $this->assertSame([['bearerAuth' => []]], $operation['security'], "$method $path");
                $this->assertArrayHasKey('401', $operation['responses'], "$method $path");
            }
        }
    }

    public function testRegistrationRoutesArePublic(): void
    {
        $paths = $this->spec()['paths'];
        foreach ([['/v1/users', 'post'], ['/v1/email-verifications', 'post'], ['/v1/schools', 'get'], ['/v1/categories', 'get'],
            ['/v1/sessions', 'post'], ['/v1/verification-links', 'post']] as [$path, $method]) {
            $this->assertSame([], $paths[$path][$method]['security'], "$method $path");
        }
    }

    public function testWriteOperationsRequireTheBearerToken(): void
    {
        $paths = $this->spec()['paths'];
        foreach ([['/v1/events', 'post'], ['/v1/events/{id}', 'patch'], ['/v1/events/{id}', 'delete'],
            ['/v1/faq', 'post'], ['/v1/faq/{id}', 'patch'], ['/v1/faq/{id}', 'delete'],
            ['/v1/events/{id}/registration', 'post'], ['/v1/events/{id}/registration', 'delete']] as [$path, $method]) {
            $this->assertSame([['bearerAuth' => []]], $paths[$path][$method]['security'], "$method $path");
            $this->assertArrayHasKey('401', $paths[$path][$method]['responses'], "$method $path");
        }
    }

    public function testVersionAndV1Prefix(): void
    {
        $spec = $this->spec();

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame('.', $spec['servers'][0]['url'], 'relative to /docs: paths already carry /v1');
        foreach (array_keys($spec['paths']) as $path) {
            $this->assertTrue(str_starts_with((string) $path, '/v1/') || $path === '/health', "$path outside /v1");
        }
        $this->assertStringContains('/v1', $spec['info']['description']);
        $this->assertStringContains('application/problem+json', $spec['info']['description']);
    }

    public function testSchemasUseOpenApi31Keywords(): void
    {
        $found = [];
        $walk = function (mixed $node, string $path, bool $inSchema) use (&$walk, &$found): void {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                $isSchema = $inSchema || $key === 'schema' || $key === 'schemas' || $key === 'properties' || $key === 'items';
                if ($key === 'nullable' || ($inSchema && $key === 'example')) {
                    $found[] = "$path.$key";
                }
                if ($key === 'examples' && $inSchema && !array_is_list((array) $value)) {
                    $found[] = "$path.examples (must be a list)";
                }
                $walk($value, "$path.$key", $isSchema);
            }
        };
        $walk($this->spec(), '', false);

        $this->assertSame([], $found);
    }

    public function testErrorResponsesAreProblemDetails(): void
    {
        $spec = $this->spec();
        $problem = $spec['components']['schemas']['Problem'];
        $this->assertArrayNotHasKey('Error', $spec['components']['schemas'], 'renamed Problem');
        $this->assertSame(['type', 'title', 'status', 'detail', 'code', 'requestId'], $problem['required']);
        foreach (['type', 'title', 'status', 'detail', 'instance', 'code', 'requestId', 'errors', 'retryAfter'] as $member) {
            $this->assertArrayHasKey($member, $problem['properties'], $member);
        }
        $this->assertSame(['field', 'message'], $problem['properties']['errors']['items']['required']);

        $responses = $spec['components']['responses'];
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                foreach ($operation['responses'] as $status => $response) {
                    if ((int) $status < 400) {
                        continue;
                    }
                    $ref = $response['$ref'] ?? null;
                    $resolved = $ref === null ? $response : $responses[substr($ref, strlen('#/components/responses/'))];
                    $this->assertSame(['application/problem+json'], array_keys($resolved['content'] ?? []), "$method $path $status");
                    $this->assertSame('#/components/schemas/Problem', $resolved['content']['application/problem+json']['schema']['$ref'],
                        "$method $path $status");
                }
            }
        }
    }

    public function testMoneySchemaMatchesMoneyDto(): void
    {
        $schemas = $this->spec()['components']['schemas'];

        $this->assertSame(array_keys((new MoneyDto(1500))->jsonSerialize()), $schemas['Money']['required']);
        $this->assertSame(MoneyDto::CURRENCIES, $schemas['Money']['properties']['currency']['enum']);
        $this->assertSame('#/components/schemas/Money', $schemas['Event']['properties']['price']['$ref']);
        $this->assertSame('#/components/schemas/Money', $schemas['EventCreate']['properties']['price']['$ref']);
        $this->assertArrayNotHasKey('isPaid', $schemas['EventCreate']['properties'], 'derived, refused in a request');
        $pattern = '/' . $schemas['Money']['properties']['amount']['pattern'] . '/';
        foreach (['15.00' => true, '0' => true, '15.5' => true, '1.999' => false, '-1' => false, 'abc' => false] as $amount => $valid) {
            $this->assertSame($valid, preg_match($pattern, (string) $amount) === 1 && MoneyDto::parseCents((string) $amount) !== null, (string) $amount);
        }
    }

    public function testQueryParametersMatchTheQueryClasses(): void
    {
        $paths = $this->spec()['paths'];
        $cases = [
            '/v1/events'   => [...array_keys(EventFindQuery::rules()), 'ids', 'categories', 'creatorId'],
            '/v1/creators' => [...array_keys(CreatorFindQuery::rules()), 'ids'],
            '/v1/faq'      => [...array_keys(FaqFindQuery::rules()), 'ids'],
            '/v1/plannings' => array_keys(PlanningFindQuery::rules()),
        ];
        foreach ($cases as $path => $expected) {
            $documented = array_map(static fn (array $p): string => $p['name'], $paths[$path]['get']['parameters']);
            sort($documented);
            sort($expected);
            $this->assertSame($expected, $documented, $path);
            foreach ($documented as $name) {
                $this->assertTrue(preg_match('/^[a-z][a-zA-Z]*$/', $name) === 1, "$path ?$name is camelCase");
            }
        }
        $sortBy = static fn (string $path): array => array_values(array_filter($paths[$path]['get']['parameters'],
            static fn (array $p): bool => $p['name'] === 'sortBy'))[0]['schema']['enum'];
        $this->assertSame(['startAt', 'createdAt', 'title', 'price'], $sortBy('/v1/events'));
        $this->assertSame(['displayName', 'createdAt'], $sortBy('/v1/creators'));
        $this->assertSame(['sortOrder', 'question', 'createdAt'], $sortBy('/v1/faq'));
    }

    public function testEverySpecFileParsesToAMapping(): void
    {
        foreach (glob(self::SPEC_DIR . '/*.yaml') ?: [] as $file) {
            $this->assertNotSame([], OpenApiSpec::parseFile($file), basename($file));
        }
    }

    public function testBearerTokenIsOfferedButOptional(): void
    {
        $spec = $this->spec();

        $this->assertSame(['type' => 'http', 'scheme' => 'bearer'], array_intersect_key(
            $spec['components']['securitySchemes']['bearerAuth'],
            ['type' => 0, 'scheme' => 0]
        ));
        $this->assertSame('{}', json_encode($spec['security'][0]), 'public routes stay callable without token');
        $this->assertSame(['bearerAuth' => []], $spec['security'][1]);
    }
}
