<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\Legal\LegalService;
use App\Model\Legal\LegalUpdateDto;

final class LegalController extends Controller
{
    public function __construct(private readonly LegalService $legal)
    {
    }

    public function show(Request $request): Response
    {
        $slug = (string) $request->param('slug');

        return $this->ok($this->legal->findBySlug($slug));
    }

    public function update(Request $request): Response
    {
        $userId = $this->userId($request);
        $dto = LegalUpdateDto::fromArray($request->json());

        return $this->ok($this->legal->update((string) $request->param('slug'), $dto, $userId));
    }
}
