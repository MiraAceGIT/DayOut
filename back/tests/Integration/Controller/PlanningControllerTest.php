<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use Tests\HttpTestCase;
use Tests\Support\SeedIds;

/**
 * Seed : planning f3..01 de Yovanne, samedi 2026-11-07, avec l'evenement 1 (soiree 20h-2h UTC).
 * Evenement 2 : 2026-11-14 18h30-20h30 UTC. Les regles de calcul (ordre, trajets, conflits) sont dans
 * tests/Unit/Model/Planning ; ici l'authentification, la propriete et le contrat HTTP.
 */
final class PlanningControllerTest extends HttpTestCase
{
    private const PASSWORD = 'Password!2026';

    private const SEED_PLANNING = 'f3000000-0000-0000-0000-000000000001';
    private const DEMO_PLANNING = 'f3000000-0000-0000-0000-000000000002';

    /** @return array<string, string> cookie + CSRF d'une session ouverte */
    private function signIn(string $email): array
    {
        $response = $this->post('/v1/sessions', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertStatus(201, $response);
        $this->assertSame(1, preg_match('/^dayout_session=([0-9a-f]{64});/', (string) $response->header('Set-Cookie'), $match));
        return ['Cookie' => 'dayout_session=' . $match[1], 'X-CSRF-Token' => $response->json()['data']['csrfToken']];
    }

    public function testEveryRouteRequiresAuthentication(): void
    {
        $planning = '/v1/plannings/' . self::SEED_PLANNING;
        foreach ([['GET', '/v1/plannings'], ['POST', '/v1/plannings'], ['GET', $planning], ['PATCH', $planning], ['DELETE', $planning],
            ['GET', "$planning/legs"], ['PUT', "$planning/events/" . SeedIds::event(1)], ['DELETE', "$planning/events/" . SeedIds::event(1)]]
            as [$method, $path]) {
            $this->assertError(401, 'UNAUTHORIZED', $this->request($method, $path, $method === 'GET' ? null : ['name' => 'x']));
        }
    }

    public function testTheOwnerReadsTheirPlanningWithItsEventsAndLegs(): void
    {
        $yovanne = $this->signIn('yovanne@isep.fr');

        $list = $this->get('/v1/plannings', $yovanne);
        $this->assertStatus(200, $list);
        $this->assertSame('no-store', $list->header('Cache-Control'));
        $this->assertSame([
            ['id' => self::SEED_PLANNING, 'name' => 'Soirée de rentrée', 'day' => '2026-11-07', 'travelMode' => 'transit', 'eventCount' => 1],
            ['id' => 'f3000000-0000-0000-0000-000000000003', 'name' => 'Samedi sport et karaoké', 'day' => '2027-01-09', 'travelMode' => 'transit', 'eventCount' => 2],
            ['id' => self::DEMO_PLANNING, 'name' => 'Samedi inter-écoles', 'day' => '2027-01-16', 'travelMode' => 'transit', 'eventCount' => 4],
        ], $list->json()['data']['items']);

        $detail = $this->get('/v1/plannings/' . self::SEED_PLANNING, $yovanne);
        $this->assertStatus(200, $detail);
        $planning = $detail->json()['data'];
        $this->assertSame(['id', 'name', 'day', 'travelMode', 'events', 'legs'], array_keys($planning));
        $this->assertSame([SeedIds::event(1)], array_column($planning['events'], 'id'));
        $this->assertSame([], $planning['legs']);
        $this->assertSame([], $this->get('/v1/plannings/' . self::SEED_PLANNING . '/legs', $yovanne)->json()['data']);
    }

    public function testSomeoneElsesPlanningAnswers404WhateverTheAction(): void
    {
        $other = $this->signIn('bde.isep@isep.fr');
        $planning = '/v1/plannings/' . self::SEED_PLANNING;

        $this->assertSame([], $this->get('/v1/plannings', $other)->json()['data']['items']);
        foreach ([['GET', $planning], ['PATCH', $planning], ['DELETE', $planning], ['GET', "$planning/legs"],
            ['PUT', "$planning/events/" . SeedIds::event(1)], ['DELETE', "$planning/events/" . SeedIds::event(1)]] as [$method, $path]) {
            $this->assertError(404, 'PLANNING_NOT_FOUND', $this->request($method, $path, $method === 'PATCH' ? ['name' => 'Pirate'] : null, $other));
        }

        $yovanne = $this->signIn('yovanne@isep.fr');
        $this->assertSame('Soirée de rentrée', $this->get($planning, $yovanne)->json()['data']['name'], 'untouched');
        $this->assertSame([SeedIds::event(1)], array_column($this->get($planning, $yovanne)->json()['data']['events'], 'id'));
    }

    public function testCreateAddRemoveAndDeleteAPlanning(): void
    {
        $session = $this->signIn('yovanne@isep.fr');

        $created = $this->post('/v1/plannings', ['name' => 'Conference', 'day' => '2026-11-14', 'travelMode' => 'walking'], $session);
        $this->assertStatus(201, $created);
        $id = $created->json()['data']['id'];
        $path = "/v1/plannings/$id";

        $added = $this->request('PUT', "$path/events/" . SeedIds::event(2), null, $session);
        $this->assertStatus(200, $added);
        $this->assertSame([SeedIds::event(2)], array_column($added->json()['data']['events'], 'id'));
        $this->assertStatus(200, $this->request('PUT', "$path/events/" . SeedIds::event(2), null, $session));

        $this->assertError(422, 'PLANNING_EVENT_OUTSIDE_DAY', $this->request('PUT', "$path/events/" . SeedIds::event(1), null, $session));
        $this->assertError(404, 'EVENT_NOT_FOUND', $this->request('PUT', "$path/events/" . SeedIds::event(10), null, $session));

        $renamed = $this->request('PATCH', $path, ['name' => 'Conference IA'], $session);
        $this->assertSame(['Conference IA', 'walking', '2026-11-14'],
            [$renamed->json()['data']['name'], $renamed->json()['data']['travelMode'], $renamed->json()['data']['day']]);

        $removed = $this->request('DELETE', "$path/events/" . SeedIds::event(2), null, $session);
        $this->assertSame([], $removed->json()['data']['events']);
        $this->assertError(404, 'PLANNING_EVENT_NOT_FOUND', $this->request('DELETE', "$path/events/" . SeedIds::event(2), null, $session));

        $this->assertStatus(204, $this->request('DELETE', $path, null, $session));
        $this->assertError(404, 'PLANNING_NOT_FOUND', $this->get($path, $session));
    }

    public function testWritesNeedTheCsrfTokenAndValidInput(): void
    {
        $session = $this->signIn('yovanne@isep.fr');
        $cookieOnly = ['Cookie' => $session['Cookie']];

        $this->assertError(403, 'CSRF_TOKEN_INVALID', $this->post('/v1/plannings', ['name' => 'x', 'day' => '2026-11-14'], $cookieOnly));
        $error = $this->assertError(422, 'VALIDATION_ERROR', $this->post('/v1/plannings', ['name' => '', 'day' => '2026-02-30'], $session));
        $this->assertSame(['name', 'day'], array_keys(self::fieldErrors($error)));
        $this->assertSame(3, $this->get('/v1/plannings', $session)->json()['data']['total'], 'nothing created');
    }
}
