<?php

namespace App\Http\Controllers;

use App\Models\InAppNotification;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = $request->query('filter', 'all');
        if (! in_array($filter, ['all', 'unread', 'read'], true)) {
            $filter = 'all';
        }

        $baseQuery = InAppNotification::where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id);

        $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();

        $query = (clone $baseQuery)
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($filter === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->orderByDesc('created_at');

        $items = $query->paginate(15)->withQueryString()->through(fn (InAppNotification $n) => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->data['title'] ?? 'Notification',
            'message' => $n->data['message'] ?? '',
            'destination' => $this->notifications->safeDestinationForUser($user, $n->data['destination'] ?? null),
            'is_read' => $n->read_at !== null,
            'read_at' => $n->read_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'created_at' => $n->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'created_at_relative' => $n->created_at?->diffForHumans(),
        ]);

        return Inertia::render('Notifications/Index', [
            'notificationList' => $items,
            'unreadCount' => $unreadCount,
            'filter' => $filter,
            'portalRole' => $user->roleName(),
        ]);
    }

    public function markAsRead(Request $request, string $id): RedirectResponse
    {
        $notification = InAppNotification::findOrFail($id);
        $user = $request->user();

        if (
            $notification->notifiable_type !== $user->getMorphClass()
            || (int) $notification->notifiable_id !== (int) $user->id
        ) {
            abort(403);
        }

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $user = $request->user();

        InAppNotification::where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back();
    }
}
