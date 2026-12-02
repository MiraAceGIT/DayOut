<?php
declare(strict_types=1);

namespace Tests\Integration\Controller;

use App\Shared\Uuid7;
use Tests\HttpTestCase;
use Tests\Support\SeedIds;

final class CreatorControllerTest extends HttpTestCase
{
    public function testListsOnlyApprovedCreatorsWithTheirPublicProfile(): void
    {
        $response = $this->get('/v1/creators');

        $this->assertStatus(200, $response);
        $data = $response->json()['data'];
        $ids = array_column($data['items'], 'id');
        sort($ids);
        $this->assertSame([SeedIds::BDE_ISEP, SeedIds::ORGA_EPITA, SeedIds::EPITECH], $ids, 'public UUIDs, never the internal ids');
        foreach ($ids as $id) {
            $this->assertTrue(Uuid7::isValid($id), (string) $id);
        }
        $this->assertSame(3, $data['total']);
        $this->assertSame(false, $data['hasMore']);
        foreach ($data['items'] as $creator) {
            $this->assertSame(['id', 'displayName', 'description', 'avatarUrl', 'schoolName'], array_keys($creator));
        }
    }

    public function testSameCreatorAsOnEvents(): void
    {
        $fromEvent = $this->get('/v1/events/1')->json()['data']['creator'];
        $fromList = $this->get('/v1/creators?ids=' . $fromEvent['id'])->json()['data']['items'];

        $this->assertSame([$fromEvent], $fromList);
    }

    public function testSearchAndPagination(): void
    {
        $this->assertSame([SeedIds::BDE_ISEP], array_column($this->get('/v1/creators?q=isep')->json()['data']['items'], 'id'));
        $this->assertSame([SeedIds::ORGA_EPITA], array_column($this->get('/v1/creators?schoolId=2')->json()['data']['items'], 'id'));
        $this->assertSame([SeedIds::EPITECH, SeedIds::ORGA_EPITA], array_column(
            $this->get('/v1/creators?ids=' . SeedIds::ORGA_EPITA . ',' . SeedIds::EPITECH . ',' . SeedIds::PENDING . '&sortBy=createdAt&sortDir=desc')
                ->json()['data']['items'], 'id'), 'ids by UUID, pending creator dropped');

        $page = $this->get('/v1/creators?limit=2&offset=0')->json()['data'];
        $this->assertCount(2, $page['items']);
        $this->assertSame(true, $page['hasMore']);
        $this->assertSame(3, $page['total']);
    }

    public function testInvalidQueryParametersAre422(): void
    {
        foreach (['sortBy=email' => 'sortBy', 'sortBy=display_name' => 'sortBy', 'ids=2,3' => 'ids', 'ids=' . SeedIds::BDE_ISEP . ',abc' => 'ids',
            'limit=0' => 'limit', 'hasUpcomingEvents=yes' => 'hasUpcomingEvents', 'schoolId=x' => 'schoolId'] as $query => $field) {
            $error = $this->assertError(422, 'VALIDATION_ERROR', $this->get("/v1/creators?$query"));
            $this->assertSame([$field], array_keys(self::fieldErrors($error)), $query);
        }
    }
}
