<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Admin\AbsenceCorrectionDto;
use App\Model\Admin\AdminService;
use App\Model\Admin\AdminUserFindQuery;
use App\Model\Admin\AdminUserUpdateDto;

final class AdminController extends Controller
{
    public function __construct(private readonly AdminService $admin)
    {
    }

    public function stats(Request $request): Response
    {
        return $this->ok($this->admin->stats($this->userId($request)));
    }

    public function findUsers(Request $request): Response
    {
        $query = AdminUserFindQuery::fromQuery($request->query());

        return $this->ok($this->admin->findUsers($query, $this->userId($request)));
    }

    public function updateUser(Request $request): Response
    {
        $id = $this->idParam($request, 'User not found');
        $dto = AdminUserUpdateDto::fromArray($request->json());

        return $this->ok($this->admin->updateUser($id, $dto, $this->userId($request)));
    }

    public function findAbsences(Request $request): Response
    {
        return $this->ok($this->admin->findAbsences($this->idParam($request, 'User not found'), $this->userId($request)))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    public function correctAbsence(Request $request): Response
    {
        $id = $this->idParam($request, 'User not found');
        $registrationId = $this->idParam($request, 'Absence not found', 'registrationId');
        $dto = AbsenceCorrectionDto::fromArray($request->json());

        return $this->ok($this->admin->correctAbsence($id, $registrationId, $dto, $this->userId($request)));
    }

    public function deleteUser(Request $request): Response
    {
        $this->admin->deleteUser($this->idParam($request, 'User not found'), $this->userId($request));

        return $this->noContent();
    }
}
