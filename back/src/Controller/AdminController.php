<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\RequireRole;
use App\Core\Request;
use App\Core\Response;
use App\Model\Admin\AdminService;
use App\Model\Admin\AdminUserFindQuery;
use App\Model\Admin\AdminUserUpdateDto;
use App\Model\User\Role;

final class AdminController extends Controller
{
    public function __construct(private readonly AdminService $admin)
    {
    }

    #[RequireRole(Role::Admin->value)]
    public function stats(Request $request): Response
    {
        return $this->ok($this->admin->stats($this->userId($request)));
    }

    #[RequireRole(Role::Admin->value)]
    public function findUsers(Request $request): Response
    {
        $query = AdminUserFindQuery::fromQuery($request->query());

        return $this->ok($this->admin->findUsers($query, $this->userId($request)));
    }

    #[RequireRole(Role::Admin->value)]
    public function updateUser(Request $request): Response
    {
        $id = $this->idParam($request, 'User not found');
        $dto = AdminUserUpdateDto::fromArray($request->json());

        return $this->ok($this->admin->updateUser($id, $dto, $this->userId($request)));
    }

    #[RequireRole(Role::Admin->value)]
    public function deleteUser(Request $request): Response
    {
        $this->admin->deleteUser($this->idParam($request, 'User not found'), $this->userId($request));

        return $this->noContent();
    }
}
