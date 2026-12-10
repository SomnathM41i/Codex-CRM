<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Queries\Platform\OrganizationOverviewQuery;
use Inertia\Inertia;
use Inertia\Response;

class PlatformDashboardController extends Controller
{
    public function __invoke(OrganizationOverviewQuery $overview): Response
    {
        return Inertia::render('platform/dashboard', [
            'totals' => $overview->totals(),
            'organizations' => $overview->paginate(),
        ]);
    }
}
