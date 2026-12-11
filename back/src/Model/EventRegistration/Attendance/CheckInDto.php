<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

/**
 * Entree validee : qui est entre, et quand. Volontairement sans JsonSerializable : json_encode sort les proprietes
 * publiques dans la reponse, mais le journal (ContextSanitizer) n'ecrit que le nom de la classe, pas l'identite.
 */
final readonly class CheckInDto
{
    public function __construct(
        public string $registrationId,
        public string $checkedInAt,
        public CheckInParticipantDto $participant,
    ) {
    }
}
