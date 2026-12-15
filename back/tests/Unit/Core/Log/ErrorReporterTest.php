<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Log;

use App\Core\Log\ErrorReporter;
use App\Core\Log\Log;
use RuntimeException;
use Sentry\Severity;
use Tests\Support\RecordingTransport;
use Tests\TestCase;

final class ErrorReporterTest extends TestCase
{
    private const DSN = 'https://cle@o1.ingest.de.sentry.io/2';

    public function tearDown(): void
    {
        ErrorReporter::disable();
    }

    public function testNothingIsSentWithoutDsn(): void
    {
        $transport = new RecordingTransport();
        ErrorReporter::configure(null, 'dev', '/app', $transport);

        ErrorReporter::exception(new RuntimeException('boom'));
        ErrorReporter::fatal('Allowed memory size exhausted');

        $this->assertSame([], $transport->events);
    }

    public function testExceptionIsSentWithEnvironmentAndRequestId(): void
    {
        $transport = new RecordingTransport();
        ErrorReporter::configure(self::DSN, 'prod', '/app', $transport);

        ErrorReporter::exception(new RuntimeException('boom'));

        $this->assertCount(1, $transport->events);
        $event = $transport->events[0];
        $this->assertSame('prod', $event->getEnvironment());
        $this->assertSame(Log::requestId(), $event->getTags()['request_id'] ?? null);
        $this->assertSame(['RuntimeException', 'boom'],
            [$event->getExceptions()[0]->getType(), $event->getExceptions()[0]->getValue()]);
        $this->assertSame(null, $event->getRequest()['url'] ?? null, 'no request data (IP, cookies, body)');
    }

    public function testFatalErrorIsSentAsFatalMessage(): void
    {
        $transport = new RecordingTransport();
        ErrorReporter::configure(self::DSN, 'dev', '/app', $transport);

        ErrorReporter::fatal('Allowed memory size exhausted (src/Foo.php:12)');

        $this->assertCount(1, $transport->events);
        $this->assertSame('Allowed memory size exhausted (src/Foo.php:12)', $transport->events[0]->getMessage());
        $this->assertTrue($transport->events[0]->getLevel() == Severity::fatal(), 'fatal level');
    }
}
