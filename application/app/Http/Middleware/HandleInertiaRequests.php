<?php

namespace App\Http\Middleware;

use App\Models\InAppNotification;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $role = $user?->primaryRole();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $role?->name,
                    'role_label' => $role?->label,
                    'permissions' => $role
                        ? $role->permissions()->pluck('name')->values()->all()
                        : [],
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
            'notifications' => fn () => $this->shareNotifications($user),
        ];
    }

    private function shareNotifications($user): ?array
    {
        if (! $user) {
            return null;
        }

        $service = app(NotificationService::class);
        $base = InAppNotification::where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id);

        return [
            'unread_count' => (clone $base)->whereNull('read_at')->count(),
            'recent' => (clone $base)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
                ->map(fn (InAppNotification $n) => [
                    'id' => $n->id,
                    'type' => $n->type,
                    'title' => $n->data['title'] ?? 'Notification',
                    'message' => $n->data['message'] ?? '',
                    'destination' => $service->safeDestinationForUser($user, $n->data['destination'] ?? null),
                    'is_read' => $n->read_at !== null,
                    'created_at_relative' => $n->created_at?->diffForHumans(),
                ])
                ->values()
                ->all(),
        ];
    }
}
