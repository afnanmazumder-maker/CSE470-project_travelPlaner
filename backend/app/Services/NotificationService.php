<?php

namespace App\Services;

use App\Mail\TripReminderMail;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * R18: creates a notification once, stores it in the inbox and emails it,
 * following the traveler's preferences. Other features can call notify() too.
 */
class NotificationService
{
    /** @var array<int, NotificationPreference> */
    private array $preferences = [];

    /**
     * Sends one notification unless the traveler already got it (same dedupe key)
     * or turned both channels off for this type. Returns the new notification or null.
     *
     * @param  array{url?: string|null, budget_id?: int|null, booking_id?: int|null, scheduled_at?: mixed}  $extra
     */
    public function notify(User $user, string $type, string $dedupeKey, string $title, string $message, array $extra = []): ?Notification
    {
        $preference = $this->preferenceFor($user);
        $inApp = $preference->allows($type, 'in_app');
        $email = $preference->allows($type, 'email');

        if (! $inApp && ! $email) {
            return null;
        }

        if (Notification::where('user_id', $user->id)->where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }

        $notification = new Notification([
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'url' => $extra['url'] ?? null,
            'budget_id' => $extra['budget_id'] ?? null,
            'booking_id' => $extra['booking_id'] ?? null,
            'scheduled_at' => $extra['scheduled_at'] ?? null,
            'dedupe_key' => $dedupeKey,
            'in_app' => $inApp,
        ]);
        $notification->user()->associate($user);

        try {
            // A savepoint, so a duplicate from a parallel scan does not abort an outer transaction.
            DB::transaction(fn () => $notification->save());
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($email) {
            Mail::to($user)->send(new TripReminderMail($notification));
            $notification->forceFill(['sent_at' => now()])->save();
        }

        return $notification;
    }

    public function preferenceFor(User $user): NotificationPreference
    {
        return $this->preferences[$user->id] ??= NotificationPreference::for($user);
    }

    /**
     * Forgets cached settings, e.g. after the traveler changed them.
     */
    public function forgetPreferences(): void
    {
        $this->preferences = [];
    }
}
