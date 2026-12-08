<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\Legal\LegalService;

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
}
