<?php
declare(strict_types=1);

namespace App\Model\Contact;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\Common\PageDto;
use App\Model\User\UserService;

final class ContactMessageService
{
    public function __construct(
        private readonly ContactMessageDao $messages,
        private readonly UserService $users,
        private readonly Clock $clock,
    ) {
    }

    /** `$userId` : compte connecte, sinon null (visiteur). */
    public function create(ContactMessageCreateDto $dto, ?string $userId): ContactReceiptDto
    {
        if ($dto->botTrapFilled) {
            // Robot : meme reponse qu'un vrai message, sans rien enregistrer.
            Log::audit('contact.create', 'contact_message', null, 'blocked', ['reason' => 'bot_trap']);
            return ContactMessageMapper::toReceiptDto($dto);
        }

        $id = $this->messages->create(ContactMessageMapper::toRow($dto, $userId));
        Log::audit('contact.create', 'contact_message', $id, 'success', ['user_id' => $userId]);

        return ContactMessageMapper::toReceiptDto($dto);
    }

    /** @return PageDto<ContactMessageDto> */
    public function findMany(ContactMessageFindQuery $query, string $actorId): PageDto
    {
        $this->assertAdmin($actorId);
        [$rows, $total] = $this->messages->findManyForAdmin($query->page);

        return PageDto::of(ContactMessageMapper::toDtos($rows), $query->page, $total);
    }

    public function findOne(string $id, string $actorId): ContactMessageDto
    {
        $this->assertAdmin($actorId);

        return $this->find($id);
    }

    /** Idempotent : un message deja traite est renvoye tel quel. */
    public function markHandled(string $id, string $actorId): ContactMessageDto
    {
        $this->assertAdmin($actorId);
        $this->find($id);
        if ($this->messages->markHandled($id, $actorId, $this->clock->now()) > 0) {
            Log::audit('contact.handle', 'contact_message', $id, 'success', ['admin_id' => $actorId]);
        }

        return $this->find($id);
    }

    private function find(string $id): ContactMessageDto
    {
        return ContactMessageMapper::toDto($this->messages->findForAdminById($id) ?? throw ContactException::notFound($id));
    }

    private function assertAdmin(string $actorId): void
    {
        if (!$this->users->isAdmin($actorId)) {
            throw ContactException::adminRequired();
        }
    }
}
