<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

/** Valeurs de attendance_events.kind : une ligne du journal du score. */
enum AttendanceEventKind: string
{
    case Attended = 'attended';
    case NoShow = 'no_show';
    case CancelledLate = 'cancelled_late';
    case PaidClick = 'paid_click';
    case Corrected = 'corrected';
    case PauseEnded = 'pause_ended';
}
