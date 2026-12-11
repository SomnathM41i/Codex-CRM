<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Notifications\NotificationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's own notifications (§11). Every query goes through $user->notifications(),
 * so nobody can read or mark someone else's: another user's notification id is a 404.
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $unreadOnly = $request->query('filter') === 'unread';
        $timezone = $this->timezone($user);

        $items = $user->notifications()
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->paginate(25)->withQueryString()
            ->through(fn (DatabaseNotification $n) => NotificationPresenter::item($n, $timezone));

        return Inertia::render('notifications/index', [
            'notifications' => $items,
            'filter' => $unreadOnly ? 'unread' : 'all',
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    /** For the bell: the unread count and the newest few, polled by the browser. */
    public function summary(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $timezone = $this->timezone($user);

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->limit((int) config('crm.notifications.bell_size'))->get()
                ->map(fn (DatabaseNotification $n) => NotificationPresenter::item($n, $timezone))->values(),
        ]);
    }

    /** Marks one notification read and goes to what it is about. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        /** @var DatabaseNotification $found */
        $found = $this->user($request)->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();

        /** @var array<string, mixed> $data */
        $data = $found->data;

        return redirect()->to(NotificationPresenter::text($data)['url']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', __('All notifications marked as read.'));
    }

    private function timezone(User $user): ?string
    {
        return $user->organization_id === null ? null : $user->organization?->timezone;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
