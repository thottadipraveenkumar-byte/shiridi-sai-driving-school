<?php

namespace App\Http\Controllers;

use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Services\AuditLogger;
use App\Services\PhoneNumberValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NotificationPreferenceController extends Controller
{
    public function __construct(
        private readonly PhoneNumberValidator $phoneValidator,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): Response
    {
        $user = $request->user();
        $pref = NotificationPreference::firstOrCreate(
            ['user_id' => $user->id],
            ['email_enabled' => true, 'whatsapp_enabled' => false, 'whatsapp_opted_in' => false],
        );

        $defaultPhone = $pref->whatsapp_phone_e164 ?: ($user->phone ?? '');

        return Inertia::render('Notifications/Preferences', [
            'portalRole' => $user->roleName(),
            'preference' => [
                'email_enabled' => (bool) $pref->email_enabled,
                'whatsapp_enabled' => (bool) $pref->whatsapp_enabled,
                'whatsapp_opted_in' => (bool) $pref->whatsapp_opted_in,
                'whatsapp_phone' => $defaultPhone,
                'whatsapp_opt_in_at' => $pref->whatsapp_opt_in_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'whatsapp_opt_out_at' => $pref->whatsapp_opt_out_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'has_active_consent' => $pref->hasActiveWhatsAppConsent(),
            ],
            'userEmail' => $user->email,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'email_enabled' => ['required', 'boolean'],
            'whatsapp_enabled' => ['required', 'boolean'],
            'whatsapp_opted_in' => ['required', 'boolean'],
            'whatsapp_phone' => ['nullable', 'string', 'max:25'],
        ]);

        $e164 = null;
        if (! empty($validated['whatsapp_phone'])) {
            $e164 = $this->phoneValidator->normalizeToE164(
                $validated['whatsapp_phone'],
                (string) config('services.whatsapp.default_country_code', '+91'),
            );

            if ($e164 === null) {
                throw ValidationException::withMessages([
                    'whatsapp_phone' => 'Enter a valid mobile number with country code (e.g. +919876543210 or 10-digit Indian mobile).',
                ]);
            }
        }

        if ($validated['whatsapp_opted_in'] && $e164 === null) {
            throw ValidationException::withMessages([
                'whatsapp_phone' => 'A valid WhatsApp phone number is required to grant WhatsApp consent.',
            ]);
        }

        $pref = NotificationPreference::firstOrCreate(
            ['user_id' => $user->id],
            ['email_enabled' => true, 'whatsapp_enabled' => false, 'whatsapp_opted_in' => false],
        );

        $old = [
            'email_enabled' => $pref->email_enabled,
            'whatsapp_enabled' => $pref->whatsapp_enabled,
            'whatsapp_opted_in' => $pref->whatsapp_opted_in,
        ];

        $isOptingIn = (bool) $validated['whatsapp_opted_in'];
        $wasOptedIn = (bool) $pref->whatsapp_opted_in;

        $pref->update([
            'email_enabled' => (bool) $validated['email_enabled'],
            'whatsapp_enabled' => $isOptingIn ? (bool) $validated['whatsapp_enabled'] : false,
            'whatsapp_opted_in' => $isOptingIn,
            'whatsapp_phone_e164' => $e164,
            'whatsapp_opt_in_at' => $isOptingIn
                ? ($wasOptedIn ? $pref->whatsapp_opt_in_at : now())
                : $pref->whatsapp_opt_in_at,
            'whatsapp_opt_out_at' => ! $isOptingIn && $wasOptedIn ? now() : ($isOptingIn ? null : $pref->whatsapp_opt_out_at),
            'whatsapp_consent_source' => $isOptingIn ? 'portal_preferences' : $pref->whatsapp_consent_source,
            'updated_by' => $user->id,
        ]);

        if (! $isOptingIn || ! $validated['whatsapp_enabled']) {
            NotificationDelivery::where('recipient_user_id', $user->id)
                ->where('channel', 'whatsapp')
                ->whereIn('status', [NotificationDelivery::STATUS_PENDING, NotificationDelivery::STATUS_RETRY_SCHEDULED])
                ->update([
                    'status' => NotificationDelivery::STATUS_CANCELLED,
                    'failure_category' => 'consent_revoked',
                    'failure_message' => 'Cancelled due to recipient opt-out or disabled preference.',
                ]);
        }

        $this->audit->log(
            action: 'notification_preference.updated',
            actor: $user,
            auditable: $pref,
            oldValues: $old,
            newValues: [
                'email_enabled' => $pref->email_enabled,
                'whatsapp_enabled' => $pref->whatsapp_enabled,
                'whatsapp_opted_in' => $pref->whatsapp_opted_in,
            ],
            request: $request,
        );

        return back()->with('success', 'Notification preferences updated.');
    }

    public function optOutWhatsApp(Request $request): RedirectResponse
    {
        $user = $request->user();
        $pref = NotificationPreference::firstOrCreate(
            ['user_id' => $user->id],
            ['email_enabled' => true, 'whatsapp_enabled' => false, 'whatsapp_opted_in' => false],
        );

        $pref->update([
            'whatsapp_enabled' => false,
            'whatsapp_opted_in' => false,
            'whatsapp_opt_out_at' => now(),
            'updated_by' => $user->id,
        ]);

        NotificationDelivery::where('recipient_user_id', $user->id)
            ->where('channel', 'whatsapp')
            ->whereIn('status', [NotificationDelivery::STATUS_PENDING, NotificationDelivery::STATUS_RETRY_SCHEDULED])
            ->update([
                'status' => NotificationDelivery::STATUS_CANCELLED,
                'failure_category' => 'opted_out',
                'failure_message' => 'Cancelled immediately due to WhatsApp opt-out.',
            ]);

        $this->audit->log(
            action: 'whatsapp.opted_out',
            actor: $user,
            auditable: $pref,
            newValues: ['whatsapp_opted_in' => false, 'whatsapp_enabled' => false],
            request: $request,
        );

        return back()->with('success', 'You have opted out of WhatsApp notifications.');
    }
}
