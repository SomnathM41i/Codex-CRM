<?php

namespace App\Http\Controllers\Organization;

use App\Actions\LeadConfig\SaveLeadCategory;
use App\Actions\LeadConfig\SaveLeadSource;
use App\Actions\LeadConfig\SaveLeadStatus;
use App\Enums\LeadStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\LeadCategoryRequest;
use App\Http\Requests\Organization\LeadSourceRequest;
use App\Http\Requests\Organization\LeadStatusRequest;
use App\Models\LeadCategory;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lead statuses, sources and categories (one screen, three lists). Nothing is deleted:
 * values are deactivated so existing leads and history keep their labels.
 */
class LeadSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('organization/lead-settings', [
            'statuses' => LeadStatus::query()->withCount('leads')->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (LeadStatus $s) => [
                    'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'stage' => $s->stage->value, 'color' => $s->color,
                    'sort_order' => $s->sort_order, 'is_default' => $s->is_default, 'is_system' => $s->is_system,
                    'is_active' => $s->is_active, 'leads_count' => $s->leads_count,
                ]),
            'sources' => LeadSource::query()->orderByDesc('is_system')->orderBy('name')->get()
                ->map(fn (LeadSource $s) => [
                    'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'is_system' => $s->is_system, 'is_active' => $s->is_active,
                ]),
            'categories' => LeadCategory::query()->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (LeadCategory $c) => [
                    'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'color' => $c->color,
                    'sort_order' => $c->sort_order, 'is_active' => $c->is_active,
                ]),
            'stages' => LeadStage::options(),
        ]);
    }

    public function storeStatus(LeadStatusRequest $request, SaveLeadStatus $save): RedirectResponse
    {
        $save->handle(null, $request->validated());

        return back()->with('success', __('Status added.'));
    }

    public function updateStatus(LeadStatusRequest $request, LeadStatus $status, SaveLeadStatus $save): RedirectResponse
    {
        $save->handle($status, $request->validated());

        return back()->with('success', __('Status saved.'));
    }

    public function storeSource(LeadSourceRequest $request, SaveLeadSource $save): RedirectResponse
    {
        $save->handle(null, $request->validated());

        return back()->with('success', __('Source added.'));
    }

    public function updateSource(LeadSourceRequest $request, LeadSource $source, SaveLeadSource $save): RedirectResponse
    {
        $save->handle($source, $request->validated());

        return back()->with('success', __('Source saved.'));
    }

    public function storeCategory(LeadCategoryRequest $request, SaveLeadCategory $save): RedirectResponse
    {
        $save->handle(null, $request->validated());

        return back()->with('success', __('Category added.'));
    }

    public function updateCategory(LeadCategoryRequest $request, LeadCategory $category, SaveLeadCategory $save): RedirectResponse
    {
        $save->handle($category, $request->validated());

        return back()->with('success', __('Category saved.'));
    }
}
