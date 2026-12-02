<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\Creator\CreatorFindQuery;
use App\Model\Creator\CreatorService;

final class CreatorController extends Controller
{
    public function __construct(private readonly CreatorService $creators)
    {
    }

    public function findMany(Request $request): Response
    {
        $query = CreatorFindQuery::fromQuery($request->query());

        return $this->ok($this->creators->findMany($query->toParams()));
    }
}
