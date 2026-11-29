<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\InAppNotification;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class NotificationService
{
    /**
     * Dispatch an in-app notification after any active DB transaction commits.
     */
    public function afterCommitNotifyUser(
        ?User $recipient,
        string $type,
        string $title,
        string $message,
        string $destination,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $idempotencyKey = null,
    ): void {
        if ($recipient === null || ! $recipient->is_active) {
            return;
        }

        // Validate destination synchronously so invalid destinations are never queued.
        $safeDestination = $this->validateDestination($destination);

        DB::afterCommit(function () use (
            $recipient,
            $type,
            $title,
            $message,
            $safeDestination,
            $entityType,
            $entityId,
            $idempotencyKey,
        ): void {
            try {
                $this->notifyUser(
                    recipient: $recipient,
                    type: $type,
                    title: $title,
                    message: $message,
                    destination: $safeDestination,
                    entityType: $entityType,
                    entityId: $entityId,
                    idempotencyKey: $idempotencyKey,
                );
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Dispatch an in-app notification to all active Admins (optionally excluding the actor).
     */
    public function afterCommitNotifyAdmins(
        string $type,
        string $title,
        string $message,
        string $destination,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $idempotencyPrefix = null,
        ?int $excludeUserId = null,
    ): void {
        $safeDestination = $this->validateDestination($destination);

        DB::afterCommit(function () use (
            $type,
            $title,
            $message,
            $safeDestination,
            $entityType,
            $entityId,
            $idempotencyPrefix,
            $excludeUserId,
        ): void {
            try {
                $admins = User::where('is_active', true)
                    ->whereHas('roles', fn ($q) => $q->where('name', Role::Admin->value))
                    ->when($excludeUserId !== null, fn ($q) => $q->where('id', '!=', $excludeUserId))
                    ->get();

                foreach ($admins as $admin) {
                    $key = $idempotencyPrefix ? "{$idempotencyPrefix}:admin:{$admin->id}" : null;
                    $this->notifyUser(
                        recipient: $admin,
                        type: $type,
                        title: $title,
                        message: $message,
                        destination: $safeDestination,
                        entityType: $entityType,
                        entityId: $entityId,
                        idempotencyKey: $key,
                    );
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Persist a minimal, idempotent in-app notification for a single recipient.
     */
    public function notifyUser(
        User $recipient,
        string $type,
        string $title,
        string $message,
        string $destination,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $idempotencyKey = null,
    ): ?InAppNotification {
        $safeDestination = $this->validateDestination($destination);

        if ($idempotencyKey !== null && InAppNotification::where('idempotency_key', $idempotencyKey)->exists()) {
            return null;
        }

        $payload = [
            'title' => Str::limit(trim($title), 140, ''),
            'message' => Str::limit(trim($message), 280, ''),
            'destination' => $safeDestination,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'status' => 'delivered',
        ];

        try {
            $notification = InAppNotification::create([
                'id' => (string) Str::uuid(),
                'type' => $type,
                'notifiable_type' => $recipient->getMorphClass(),
                'notifiable_id' => $recipient->id,
                'data' => $payload,
                'idempotency_key' => $idempotencyKey,
                'read_at' => null,
            ]);

            try {
                app(ExternalNotificationDispatcher::class)->enqueueForNotification($notification, $recipient);
            } catch (\Throwable $e) {
                report($e);
            }

            return $notification;
        } catch (QueryException $e) {
            // Gracefully absorb concurrent duplicate idempotency_key constraint violations.
            if ($idempotencyKey !== null && in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Ensure destinations are strictly safe internal application paths (no open redirects).
     */
    public function validateDestination(string $destination): string
    {
        $trimmed = trim($destination);

        if (
            $trimmed === ''
            || ! str_starts_with($trimmed, '/')
            || str_starts_with($trimmed, '//')
            || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $trimmed)
            || str_contains($trimmed, '\\')
            || ! preg_match('/^\/[a-zA-Z0-9\/_\-]*$/', $trimmed)
        ) {
            throw new InvalidArgumentException("Invalid internal notification destination: {$destination}");
        }

        return $trimmed;
    }

    /**
     * Resolve a safe destination for the given user's role, falling back to their dashboard if mismatched.
     */
    public function safeDestinationForUser(User $user, ?string $destination): string
    {
        $fallback = match ($user->roleEnum()) {
            Role::Admin => '/admin/dashboard',
            Role::Instructor => '/instructor/dashboard',
            Role::Student => '/student/dashboard',
            default => '/notifications',
        };

        if (! $destination) {
            return $fallback;
        }

        try {
            $validated = $this->validateDestination($destination);
        } catch (InvalidArgumentException) {
            return $fallback;
        }

        if ($user->hasRole(Role::Student) && ! str_starts_with($validated, '/student')) {
            return $fallback;
        }

        if ($user->hasRole(Role::Instructor) && ! str_starts_with($validated, '/instructor')) {
            return $fallback;
        }

        if ($user->hasRole(Role::Admin) && ! str_starts_with($validated, '/admin')) {
            return $fallback;
        }

        return $validated;
    }
}
