<?php
declare(strict_types=1);

namespace App\Model\Event;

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

    /** 403 s'il est publie, 404 sinon : un brouillon ne doit pas se reveler. */
    public function assertOwner(EventRecord $event, string $userId): void
    {
        if ($event->creatorId !== $userId) {
            throw $event->status === EventStatus::Published
                ? EventException::notOwner($event->id)
                : EventException::notFound($event->id);
        }
    }
}
