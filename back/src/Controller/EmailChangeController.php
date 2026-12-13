<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\Profile\EmailChangeService;

final class EmailChangeController extends Controller
{
    public function __construct(private readonly EmailChangeService $emailChanges)
    {
    }

    public function confirm(Request $request): Response
    {
        $this->emailChanges->confirm($this->validate($request, ['token' => 'required|string|max:128'])['token']);

        return $this->noContent();
    }
}
