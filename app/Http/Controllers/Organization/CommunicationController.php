<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Communications\AddNote;
use App\Actions\Communications\LogCall;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\Communications\AddNoteRequest;
use App\Http\Requests\Organization\Communications\LogCallRequest;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Logging calls and adding notes on a lead (§5.12). Both are history: no edit, no delete.
 */
class CommunicationController extends Controller
{
    public function storeCall(LogCallRequest $request, Lead $lead, LogCall $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user, $lead, $request->toCall());

        return back()->with('success', __('Call logged.'));
    }

    public function storeNote(AddNoteRequest $request, Lead $lead, AddNote $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $corrects = $request->filled('corrects_note_id') ? (int) $request->input('corrects_note_id') : null;
        $action->handle($user, $lead, trim((string) $request->input('body')), $corrects);

        return back()->with('success', $corrects === null ? __('Note added.') : __('Correction added.'));
    }
}
