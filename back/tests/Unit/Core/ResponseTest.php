<?php
declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Response;
use Tests\TestCase;

final class ResponseTest extends TestCase
{
    public function testProblemDetailsMembersAndImmutableHeaders(): void
    {
        $response = Response::problem(404, 'NOT_FOUND', 'Event not found', '/v1/events/3', 'abc123', [], ['id' => 3]);
        $withHeader = $response->withHeader('Allow', 'GET');

        $this->assertSame([
            'type' => 'about:blank', 'title' => 'Not Found', 'status' => 404, 'detail' => 'Event not found',
            'instance' => '/v1/events/3', 'code' => 'NOT_FOUND', 'requestId' => 'abc123', 'id' => 3,
        ], $response->payload());
        $this->assertSame('application/problem+json; charset=utf-8', $response->header('Content-Type'));
        $this->assertSame(null, $response->header('Allow'));
        $this->assertSame('GET', $withHeader->header('allow'));
        $this->assertArrayNotHasKey('data', (array) $response->payload(), 'no success envelope on an error');
        $this->assertArrayNotHasKey('errors', (array) Response::problem(400, 'X', 'm')->payload(), 'no empty errors[]');
    }

    public function testTitleIsTheStandardReasonPhraseOfTheStatus(): void
    {
        $expected = [400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
            405 => 'Method Not Allowed', 409 => 'Conflict', 410 => 'Gone', 415 => 'Unsupported Media Type',
            422 => 'Unprocessable Content', 429 => 'Too Many Requests', 500 => 'Internal Server Error'];
        foreach ($expected as $status => $title) {
            $this->assertSame($title, self::payload(Response::problem($status, 'X', 'm'))['title'], (string) $status);
        }
    }

    public function testExtensionMembersNeverOverwriteReservedMembers(): void
    {
        $payload = self::payload(Response::problem(409, 'EVENT_INVALID_STATUS', 'Cannot update', '/v1/events/1', 'rid',
            [['field' => 'title', 'message' => 'Required']],
            ['status' => 'cancelled', 'type' => 'x', 'title' => 'x', 'detail' => 'x', 'instance' => 'x', 'code' => 'x',
                'requestId' => 'x', 'errors' => 'x', 'currentStatus' => 'cancelled']));

        $this->assertSame(409, $payload['status']);
        $this->assertSame(['about:blank', 'Conflict', 'Cannot update', '/v1/events/1', 'EVENT_INVALID_STATUS', 'rid'],
            [$payload['type'], $payload['title'], $payload['detail'], $payload['instance'], $payload['code'], $payload['requestId']]);
        $this->assertSame([['field' => 'title', 'message' => 'Required']], $payload['errors']);
        $this->assertSame('cancelled', $payload['currentStatus'], 'a non reserved extension is kept');
    }

    /** La spec annonce latitude / longitude en number double : 48.0 ne doit pas sortir en entier 48. */
    public function testFloatsKeepTheirDecimalPointInJson(): void
    {
        $body = Response::json(['latitude' => 48.0, 'capacity' => 250])->jsonBody();

        $this->assertSame('{"data":{"latitude":48.0,"capacity":250}}', $body);
        $this->assertSame(null, Response::noContent()->jsonBody());
        $this->assertSame(null, Response::json([])->header('Content-Type'), 'application/json by default in send()');
    }
}
