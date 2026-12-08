<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Model\Event\EventSlug;
use Tests\TestCase;

final class EventSlugTest extends TestCase
{
    public function testBuildsASlugFromTheTitle(): void
    {
        $this->assertSame('soiree-de-rentree-2026', EventSlug::base('  Soirée de RENTRÉE 2026 !'));
        $this->assertSame('coeur-ete', EventSlug::base('Cœur / été'));
        $this->assertSame('evenement', EventSlug::base('🎉 !!'));
        $this->assertSame(180, strlen(EventSlug::base(str_repeat('a', 300))));
    }

    public function testTakesTheFirstFreeSuffix(): void
    {
        $this->assertSame('gala', EventSlug::firstFree('gala', ['gala-2']));
        $this->assertSame('gala-3', EventSlug::firstFree('gala', ['gala', 'gala-2', 'gala-de-noel']));
    }
}
