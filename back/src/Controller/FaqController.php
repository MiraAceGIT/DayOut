<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\RequireRole;
use App\Core\Request;
use App\Core\Response;
use App\Model\Faq\FaqCreateDto;
use App\Model\Faq\FaqFindQuery;
use App\Model\Faq\FaqService;
use App\Model\Faq\FaqUpdateDto;
use App\Model\User\Role;

final class FaqController extends Controller
{
    public function __construct(private readonly FaqService $faq)
    {
    }

    public function findMany(Request $request): Response
    {
        $query = FaqFindQuery::fromQuery($request->query());

        return $this->ok($this->faq->findMany($query->toParams()));
    }

    /** Back-office : toutes les questions, masquees comprises. */
    #[RequireRole(Role::Admin->value)]
    public function findAll(Request $request): Response
    {
        return $this->ok(['items' => $this->faq->findAll($this->userId($request))]);
    }

    public function findOne(Request $request): Response
    {
        $id = $this->faqId($request);

        return $this->ok($this->faq->findOne($id));
    }

    #[RequireRole(Role::Admin->value)]
    public function create(Request $request): Response
    {
        $userId = $this->userId($request);
        $dto = FaqCreateDto::fromArray($request->json());

        return $this->ok($this->faq->create($dto, $userId), 201);
    }

    #[RequireRole(Role::Admin->value)]
    public function update(Request $request): Response
    {
        $userId = $this->userId($request);
        $id = $this->faqId($request);
        $dto = FaqUpdateDto::fromArray($request->json());

        return $this->ok($this->faq->update($id, $dto, $userId));
    }

    #[RequireRole(Role::Admin->value)]
    public function delete(Request $request): Response
    {
        $userId = $this->userId($request);
        $this->faq->delete($this->faqId($request), $userId);

        return $this->noContent();
    }

    private function faqId(Request $request): string
    {
        return $this->idParam($request, 'FAQ entry not found');
    }
}
