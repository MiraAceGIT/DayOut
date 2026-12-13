<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Http\SessionCookie;
use App\Core\Request;
use App\Core\Response;
use App\Model\Profile\AccountDeleteDto;
use App\Model\Profile\CreatorRequestCreateDto;
use App\Model\Profile\EmailChangeCreateDto;
use App\Model\Profile\EmailChangeService;
use App\Model\Profile\PasswordChangeDto;
use App\Model\Profile\ProfileAvatar;
use App\Model\Profile\ProfileService;
use App\Model\Profile\ProfileUpdateDto;

final class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly EmailChangeService $emailChanges,
        private readonly SessionCookie $cookie,
    ) {
    }

    public function findMine(Request $request): Response
    {
        return $this->ok($this->profiles->find($this->userId($request)))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    public function update(Request $request): Response
    {
        return $this->ok($this->profiles->update($this->userId($request), ProfileUpdateDto::fromArray($request->json())));
    }

    public function updateAvatar(Request $request): Response
    {
        return $this->ok($this->profiles->setAvatar($this->userId($request), $request->body(ProfileAvatar::MEDIA_TYPES)));
    }

    public function deleteAvatar(Request $request): Response
    {
        return $this->ok($this->profiles->removeAvatar($this->userId($request)));
    }

    public function updatePassword(Request $request): Response
    {
        $this->profiles->changePassword($this->userId($request), PasswordChangeDto::fromArray($request->json()));

        return $this->noContent()->withHeader('Set-Cookie', $this->cookie->clear());
    }

    public function createEmailChange(Request $request): Response
    {
        $dto = EmailChangeCreateDto::fromArray($request->json());

        return $this->ok($this->emailChanges->request($this->userId($request), $dto), 202)
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    public function createCreatorRequest(Request $request): Response
    {
        $dto = CreatorRequestCreateDto::fromArray($request->json());

        return $this->ok($this->profiles->requestCreatorStatus($this->userId($request), $dto), 202);
    }

    public function delete(Request $request): Response
    {
        $this->profiles->delete($this->userId($request), AccountDeleteDto::fromArray($request->json()));

        return $this->noContent()->withHeader('Set-Cookie', $this->cookie->clear());
    }
}
