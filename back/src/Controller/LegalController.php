<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Dto\Legal\LegalPageUpdateDto;
use App\Model\Enums\LegalPageType;
use App\Model\Services\LegalService;

final class LegalController extends Controller
{
    public function __construct(private readonly LegalService $legal)
    {
    }

    public function findOne(Request $request): Response
    {
        return $this->ok($this->legal->findOne($this->type($request)));
    }

    public function update(Request $request): Response
    {
        $userId = $this->userId($request);
        $type = $this->type($request);
        $dto = LegalPageUpdateDto::fromArray($request->json());

        return $this->ok($this->legal->update($type, $dto, $userId));
    }

    private function type(Request $request): LegalPageType
    {
        return LegalPageType::tryFrom((string) $request->param('type')) ?? throw HttpException::notFound('Legal page not found');
    }
}
