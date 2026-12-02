<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Http;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use App\Core\HttpException;
use App\Core\Http\ExceptionRenderer;
use App\Core\Log\Log;
use App\Core\Response;
use App\Core\ValidationException;
use PDOException;
use Tests\TestCase;

final class SampleException extends BusinessException
{
    public static function of(ErrorKind $kind): self
    {
        return new self($kind, 'SAMPLE_CODE', 'Sample message', ['id' => 7], ['secret' => 'internal']);
    }
}

final class ExceptionRendererTest extends TestCase
{
    public function testRendererCopiesHttpExceptionHeaders(): void
    {
        $response = ExceptionRenderer::render(HttpException::methodNotAllowed(['GET', 'POST']));

        $this->assertSame(405, $response->status);
        $this->assertSame('GET, POST', $response->header('Allow'));
    }

    /** RFC 9457 : type, title, status, detail, instance, plus notre code stable et le requestId du log. */
    public function testErrorsAreProblemDetails(): void
    {
        $response = ExceptionRenderer::render(SampleException::of(ErrorKind::NotFound), '/v1/events/7');

        $this->assertSame(Response::PROBLEM_CONTENT_TYPE, $response->header('Content-Type'));
        $this->assertSame([
            'type'      => 'about:blank',
            'title'     => 'Not Found',
            'status'    => 404,
            'detail'    => 'Sample message',
            'instance'  => '/v1/events/7',
            'code'      => 'SAMPLE_CODE',
            'requestId' => Log::requestId(),
            'id'        => 7,
        ], self::payload($response));
    }

    public function testBusinessExceptionKindSetsStatusAndHidesContext(): void
    {
        $expected = [404 => ErrorKind::NotFound, 403 => ErrorKind::Forbidden, 409 => ErrorKind::Conflict, 422 => ErrorKind::Invalid,
            410 => ErrorKind::Gone];
        foreach ($expected as $status => $kind) {
            $payload = self::payload(ExceptionRenderer::render(SampleException::of($kind)));
            $this->assertSame([$status, $status, 'SAMPLE_CODE', 'Sample message', 7], [$payload['status'],
                ExceptionRenderer::render(SampleException::of($kind))->status, $payload['code'], $payload['detail'], $payload['id']], $kind->name);
            $this->assertArrayNotHasKey('secret', $payload, $kind->name . ' : context stays out of the response');
            $this->assertArrayNotHasKey('errors', $payload, $kind->name);
        }
    }

    private static function pdoError(string $state, int $errno, string $message): PDOException
    {
        $e = new PDOException("SQLSTATE[$state]: $errno $message");
        $e->errorInfo = [$state, $errno, $message];
        return $e;
    }

    /** @return array{0: int, 1: string, 2: string} statut, code et detail */
    private static function summary(Response $response): array
    {
        $payload = self::payload($response);
        return [$response->status, $payload['code'], $payload['detail']];
    }

    public function testTriggerBusinessRuleBecomesClientError(): void
    {
        $this->assertSame([409, 'EVENT_FULL', 'Event is full'], self::summary(ExceptionRenderer::render(self::pdoError('45000', 50304, 'Event is full'))));
        $this->assertSame(403, ExceptionRenderer::render(self::pdoError('45000', 50301, 'User is banned'))->status);
        $unknown = ExceptionRenderer::render(self::pdoError('45000', 50999, 'Some new rule'));
        $this->assertSame('BUSINESS_RULE_VIOLATION', self::payload($unknown)['code']);
    }

    public function testNativeConstraintErrorsGetGenericMessages(): void
    {
        $response = ExceptionRenderer::render(self::pdoError('23000', 1062, "Duplicate entry '1-3' for key 'uk_reg_event_user'"));

        $this->assertSame([409, 'CONFLICT', 'Resource already exists'], self::summary($response));
        $this->assertStringNotContains('uk_reg_event_user', (string) $response->jsonBody());
    }

    /** errors[] : un objet { field, message } par champ, dans l'ordre des regles (stable pour le client). */
    public function testValidationExceptionBecomes422WithErrorsPerField(): void
    {
        $response = ExceptionRenderer::render(new ValidationException([
            'title' => 'This field is required', 'price.amount' => 'Must be a decimal string', 'startAt' => 'Must be a date',
        ]), '/v1/events');
        $payload = self::payload($response);

        $this->assertSame([422, 'VALIDATION_ERROR', 'Invalid input'], self::summary($response));
        $this->assertSame('Unprocessable Content', $payload['title']);
        $this->assertSame([
            ['field' => 'title', 'message' => 'This field is required'],
            ['field' => 'price.amount', 'message' => 'Must be a decimal string'],
            ['field' => 'startAt', 'message' => 'Must be a date'],
        ], $payload['errors']);
    }

    /** Un detail en snake_case ne passe pas tel quel : les sources emettent deja des membres camelCase. */
    public function testRateLimitDetailsBecomeTheRetryAfterExtension(): void
    {
        $response = ExceptionRenderer::render(new HttpException(429, 'TOO_MANY_REQUESTS', 'Too many requests, try again later',
            ['retryAfter' => 120], null, ['Retry-After' => '120']));
        $payload = self::payload($response);

        $this->assertSame([429, 'Too Many Requests', 120, '120'], [$payload['status'], $payload['title'], $payload['retryAfter'],
            $response->header('Retry-After')]);
        $this->assertArrayNotHasKey('details', $payload);
    }

    public function testValueTooLongOrOutOfRangeIsAClientError(): void
    {
        foreach ([1406 => 'Value too long', 1264 => 'Value out of range'] as $errno => $message) {
            $response = ExceptionRenderer::render(self::pdoError('22001', $errno, "Data too long for column 'title'"));
            $this->assertSame([422, 'VALIDATION_ERROR', $message], self::summary($response), (string) $errno);
        }
    }

    public function testOtherDatabaseErrorsStayInternal(): void
    {
        $response = ExceptionRenderer::render(self::pdoError('42S22', 1054, "Unknown column 'x'"), '/v1/events');
        $payload = self::payload($response);

        $this->assertSame([500, 'INTERNAL_ERROR', 'Something went wrong'], self::summary($response));
        $this->assertSame(['type', 'title', 'status', 'detail', 'instance', 'code', 'requestId'], array_keys($payload),
            'no technical detail in a 500');
        $this->assertStringNotContains('Unknown column', (string) $response->jsonBody());
    }
}
