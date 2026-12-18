<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\RequireAuth;
use App\Core\Request;
use App\Core\Response;
use App\Model\Contact\ContactMessageCreateDto;
use App\Model\Contact\ContactMessageFindQuery;
use App\Model\Contact\ContactMessageService;
use App\Model\Contact\ContactMessageUpdateDto;

final class ContactMessageController extends Controller
{
    public function __construct(private readonly ContactMessageService $messages)
    {
    }

    /** Public : un visiteur comme un compte connecte (alors rattache au message). */
    public function create(Request $request): Response
    {
        $dto = ContactMessageCreateDto::fromArray($request->json());
        $userId = $request->attribute(RequireAuth::USER_ID);

        return $this->ok($this->messages->create($dto, is_string($userId) ? $userId : null), 201);
    }

    public function findMany(Request $request): Response
    {
        $query = ContactMessageFindQuery::fromQuery($request->query());

        return $this->ok($this->messages->findMany($query, $this->userId($request)));
    }

    public function findOne(Request $request): Response
    {
        return $this->ok($this->messages->findOne($this->messageId($request), $this->userId($request)));
    }

    public function update(Request $request): Response
    {
        $id = $this->messageId($request);
        ContactMessageUpdateDto::fromArray($request->json());

        return $this->ok($this->messages->markHandled($id, $this->userId($request)));
    }

    private function messageId(Request $request): string
    {
        return $this->idParam($request, 'Contact message not found');
    }
}
