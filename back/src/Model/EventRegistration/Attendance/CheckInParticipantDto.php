<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

/** Ce que le createur voit a l'entree pour reconnaitre la personne : nom et ecole, rien d'autre. */
final readonly class CheckInParticipantDto
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $school,
    ) {
    }
}
