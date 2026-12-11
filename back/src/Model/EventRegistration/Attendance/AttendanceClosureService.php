<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\EventRegistration\EventRegistrationDao;

/**
 * Cloture des presences : apres la fin d'un evenement, tout inscrit non scanne est absent (no_show).
 * Lancee par la tache planifiee bin/close-attendance.php ; idempotente, sans risque si elle tourne deux fois.
 */
final class AttendanceClosureService
{
    public function __construct(
        private readonly EventRegistrationDao $registrations,
        private readonly Clock $clock,
    ) {
    }

    /** @return int nombre d'inscrits passes absents */
    public function closeEndedEvents(): int
    {
        $count = $this->registrations->markNoShowsOfEndedEvents($this->clock->now());
        if ($count > 0) {
            Log::audit('registration.no_show', 'registration', null, 'success', ['count' => $count]);
        }
        return $count;
    }
}
