<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\ValidationException;
use App\Model\User\UserService;

final class EventPolicy
{
    public function __construct(private readonly UserService $users)
    {
    }

    public function assertCanManage(string $userId): void
    {
        if (!$this->users->canPublish($userId)) {
            throw EventException::creatorRequired();
        }
    }

    /** 403 s'il est publie, 404 sinon : un brouillon ne doit pas se reveler. L'admin gere tous les events. */
    public function assertOwner(EventRecord $event, string $userId): void
    {
        if ($event->creatorId !== $userId && !$this->users->isAdmin($userId)) {
            throw $event->status === EventStatus::Published
                ? EventException::notOwner($event->id)
                : EventException::notFound($event->id);
        }
    }

    /**
     * Inscrits d'un evenement (SCRUM-77) : son createur ou un admin. L'evenement d'un autre donne 403, meme termine
     * ou annule (c'est la que la presence se consulte) ; seul un brouillon reste cache (404).
     */
    public function assertCanSeeRegistrants(EventRecord $event, string $userId): void
    {
        if ($event->creatorId !== $userId && !$this->users->isAdmin($userId)) {
            throw $event->status === EventStatus::Draft
                ? EventException::notFound($event->id)
                : EventException::registrantsForbidden($event->id);
        }
    }

    /** « Reserve a mon ecole » : l'ecole du createur seulement (l'admin choisit librement). */
    public function assertOwnSchool(?string $schoolId, string $userId): void
    {
        if ($schoolId !== null && $schoolId !== $this->users->schoolIdOf($userId) && !$this->users->isAdmin($userId)) {
            throw ValidationException::field('restrictedSchoolId', 'Must be your own school');
        }
    }
}
