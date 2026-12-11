<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Notifications\NotificationPreferences;
use App\Support\Notifications\NotificationTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Notifications: which notifications the user also receives by e-mail.
 * In-app notifications are always on.
 */
class NotificationSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $mail = NotificationPreferences::mail($this->user($request));

        return Inertia::render('settings/notifications', [
            'types' => array_map(fn (string $type) => [
                'type' => $type,
                'label' => NotificationTypes::label($type),
                'mail' => $mail[$type],
                'required' => NotificationTypes::required($type),
            ], NotificationTypes::all()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail' => ['required', 'array'],
            'mail.*' => ['boolean'],
        ]);

        NotificationPreferences::save($this->user($request), $data['mail']);

        return back()->with('success', __('Notification settings saved.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
