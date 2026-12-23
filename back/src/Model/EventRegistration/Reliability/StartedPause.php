<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use DateTimeImmutable;

/** Pause qui vient de commencer : le mail part apres la transaction. */
final readonly class StartedPause
{
    /** @param list<string> $releasedEvents titres des inscriptions gratuites liberees */
    public function __construct(
        public DateTimeImmutable $until,
        public array $releasedEvents,
    ) {
    }
}
