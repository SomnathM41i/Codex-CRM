<?php

namespace App\Http\Requests\Organization;

class LeadSourceRequest extends LeadLookupRequest
{
    protected function kind(): string
    {
        return 'source';
    }

    protected function table(): string
    {
        return 'lead_sources';
    }
}
