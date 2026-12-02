<?php
declare(strict_types=1);

namespace Tests\Unit\Docs;

use App\Core\Router;
use App\Docs\OpenApiSpec;
use App\Model\Dao\PageRequest;
use App\Model\Dto\Category\CategoryDto;
use App\Model\Dto\Creator\CreatorDto;
use App\Model\Dto\Event\EventCreateDto;
use App\Model\Dto\Event\EventUpdateDto;
use App\Model\Dto\Faq\FaqCreateDto;
use App\Model\Dto\Faq\FaqDto;
use App\Model\Dto\Faq\FaqUpdateDto;
use App\Model\Dto\Legal\LegalPageDto;
use App\Model\Dto\Legal\LegalPageUpdateDto;
use App\Model\Dto\PageDto;
use App\Model\Dto\School\SchoolDto;
use App\Model\Dto\User\EmailVerificationDto;
use App\Model\Dto\User\RegisteredUserDto;
use App\Model\Dto\User\UserCreateDto;
use App\Model\Enums\CreatorStatus;
use App\Model\Enums\LegalPageType;
use App\Model\Enums\Role;
use App\Model\Mappers\EventMapper;
use ReflectionProperty;
use Tests\Support\AppRouter;
use Tests\TestCase;
use Tests\Unit\Model\Mappers\EventMapperTest;

/** La spec OpenAPI doit suivre le code : routes declarees et champs des DTO. */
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

    /** "/events/{id}" -> "/events/1" : chemin concret a tester contre les regex du Router. */
    private static function sample(string $path): string
    {
        return (string) preg_replace('#\{[^}]+\}#', '1', $path);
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
        $dtoKeys = array_keys(EventMapper::toDto(EventMapperTest::eventRow())->jsonSerialize());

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
        $keys = array_keys((new CreatorDto(1, 'Garage', null, null, null))->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['Creator']['properties']));
        $this->assertSame($keys, $schemas['Creator']['required']);
        $this->assertSame('#/components/schemas/Creator', $schemas['Event']['properties']['creator']['$ref']);
        $this->assertArrayNotHasKey('EventDetail', $schemas, 'merged into Event');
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
        $keys = array_keys((new FaqDto(1, 'Q', 'R', 0, true))->jsonSerialize());
        $this->assertSame($keys, array_keys($schemas['Faq']['properties']));
        $this->assertSame($keys, $schemas['Faq']['required']);
        $this->assertSame(array_keys(FaqCreateDto::RULES), array_keys($schemas['FaqCreate']['properties']));
        $this->assertSame(['question', 'answer'], $schemas['FaqCreate']['required']);
        $this->assertSame(array_keys(FaqUpdateDto::rules()), array_keys($schemas['FaqUpdate']['properties']));
        $this->assertArrayNotHasKey('required', $schemas['FaqUpdate']);
    }

    public function testLegalSchemasMatchTheirDtos(): void
    {
        $spec = $this->spec();
        $keys = array_keys((new LegalPageDto(LegalPageType::Cgu, 'T', 'B', '2026-01-01T00:00:00+00:00'))->jsonSerialize());
        $this->assertSame($keys, array_keys($spec['components']['schemas']['LegalPage']['properties']));
        $this->assertSame($keys, $spec['components']['schemas']['LegalPage']['required']);
        $this->assertSame(array_column(LegalPageType::cases(), 'value'), $spec['components']['schemas']['LegalPage']['properties']['type']['enum']);
        $update = $spec['components']['schemas']['LegalPageUpdate'];
        $this->assertSame(array_keys(LegalPageUpdateDto::RULES), array_keys($update['properties']));
        $this->assertArrayNotHasKey('required', $update);
        $this->assertSame(array_map(static fn (string $f): array => ['required' => [$f]], array_keys(LegalPageUpdateDto::RULES)), $update['anyOf'],
            'at least one of the fields');
        foreach (LegalPageUpdateDto::RULES as $field => $rule) {
            preg_match('/max:(\d+)/', $rule, $max);
            $this->assertSame((int) $max[1], $update['properties'][$field]['maxLength'], "$field maxLength");
            $this->assertSame('\S', $update['properties'][$field]['pattern'], "$field is not blank");
        }
        foreach (LegalPageType::cases() as $type) {
            $this->assertSame([], $spec['paths']['/legal/' . $type->value]['get']['security'], $type->value);
        }
    }

    public function testRegistrationSchemasMatchTheirDtos(): void
    {
        $schemas = $this->spec()['components']['schemas'];

        $this->assertSame(array_keys(UserCreateDto::RULES), array_keys($schemas['UserCreate']['properties']));
        $required = array_keys(array_filter(UserCreateDto::RULES, static fn (string $r): bool => str_starts_with($r, 'required')));
        $this->assertSame($required, $schemas['UserCreate']['required']);

        $registered = array_keys((new RegisteredUserDto(1, 'a@isep.fr', 'A', Role::Participant, CreatorStatus::None, false))->jsonSerialize());
        $this->assertSame($registered, array_keys($schemas['RegisteredUser']['properties']));
        $this->assertSame($registered, $schemas['RegisteredUser']['required'], 'demo_confirmation_url always present (null allowed)');

        $verification = array_keys((new EmailVerificationDto(true, CreatorStatus::None))->jsonSerialize());
        $this->assertSame($verification, array_keys($schemas['EmailVerification']['properties']));
        $this->assertSame($verification, $schemas['EmailVerification']['required']);

        $school = array_keys((new SchoolDto(1, 'ISEP', null, 'isep.fr', null))->jsonSerialize());
        $this->assertSame($school, array_keys($schemas['School']['properties']));
        $this->assertSame($school, $schemas['School']['required']);
    }

    public function testRegistrationRoutesArePublic(): void
    {
        $paths = $this->spec()['paths'];
        foreach ([['/users', 'post'], ['/email-verifications', 'post'], ['/schools', 'get'], ['/categories', 'get']] as [$path, $method]) {
            $this->assertSame([], $paths[$path][$method]['security'], "$method $path");
        }
    }

    public function testWriteOperationsRequireTheBearerToken(): void
    {
        $paths = $this->spec()['paths'];
        foreach ([['/events', 'post'], ['/events/{id}', 'patch'], ['/events/{id}', 'delete'],
            ['/faq', 'post'], ['/faq/{id}', 'patch'], ['/faq/{id}', 'delete'],
            ['/legal/cgu', 'patch'], ['/legal/mentions', 'patch']] as [$path, $method]) {
            $this->assertSame([['bearerAuth' => []]], $paths[$path][$method]['security'], "$method $path");
            $this->assertArrayHasKey('401', $paths[$path][$method]['responses'], "$method $path");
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
