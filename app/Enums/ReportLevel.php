<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Whose numbers a user may see in dashboards and reports (§5.13):
 * reports.organization → everyone, reports.team → the teams they manage, reports.own → themselves.
 */
enum ReportLevel: string
{
    use EnumHelpers;

    case Organization = 'organization';
    case Team = 'team';
    case Own = 'own';
    case None = 'none';
}
