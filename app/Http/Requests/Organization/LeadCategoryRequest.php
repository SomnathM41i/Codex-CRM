<?php

namespace App\Http\Requests\Organization;

class LeadCategoryRequest extends LeadLookupRequest
{
    protected function kind(): string
    {
        return 'category';
    }

    protected function table(): string
    {
        return 'lead_categories';
    }
}
