<?php

namespace App\Http\Requests\Organization;

class LeadStatusRequest extends LeadLookupRequest
{
    protected function kind(): string
    {
        return 'status';
    }

    protected function table(): string
    {
        return 'lead_statuses';
    }
}
