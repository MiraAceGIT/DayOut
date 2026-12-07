<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Route\RouteQuery;
use App\Model\Route\RouteService;

final class RouteController extends Controller
{
    public function __construct(private readonly RouteService $routes)
    {
    }

    public function findToEvent(Request $request): Response
    {
        $id = $this->idParam($request, 'Event not found');

        return $this->ok($this->routes->toEvent($id, RouteQuery::fromQuery($request->query())))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
