<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Budget;
use App\Models\TripMember;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R18: finds upcoming trip events and sends each reminder once:
 * check-in opening, flights within 24 hours, payments, cancellation deadlines,
 * visa deadlines (R6), document expiry (R17) and the daily digest on travel days.
 *
 * Reminders go to the person who saved the booking and, for a group trip (R16),
 * to the trip owner and every active member.
 */
class ReminderService
{
    /** Largest lead times the settings page allows, used to narrow the queries. */
    private const MAX_CHECKIN_LEAD_HOURS = 72;

    private const MAX_DEADLINE_LEAD_DAYS = 14;

    /** @var array<int, list<int>> trip id => user ids of owner and active members */
    private array $tripPeople = [];

    public function __construct(
        private NotificationService $notifications,
        private TimelineService $timeline,
        private VisaService $visas,
    ) {}

    /**
     * Runs every reminder check. With $onlyFor, only that traveler's reminders are sent.
     *
     * @return array<string, int> number of notifications sent, by type
     */
    public function scanUpcomingEvents(?User $onlyFor = null, ?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? now());
        $this->tripPeople = [];
        $this->notifications->forgetPreferences();

        return [
            'checkin_open' => $this->remindCheckIn($now, $onlyFor),
            'flight_soon' => $this->remindFlightsSoon($now, $onlyFor),
            'payment_due' => $this->remindBookingDeadline('payment_due', 'payment_due_at', $now, $onlyFor),
            'cancellation_deadline' => $this->remindBookingDeadline('cancellation_deadline', 'cancellation_deadline', $now, $onlyFor),
            'visa_deadline' => $this->remindVisaDeadline($now, $onlyFor),
            'document_expiry' => $this->remindDocumentExpiry($now, $onlyFor),
            'daily_digest' => $this->sendDailyDigest($now, $onlyFor),
        ];
    }

    /**
     * Online check-in usually opens a set time before departure; the traveler chooses that lead time.
     */
    public function remindCheckIn(Carbon $now, ?User $onlyFor = null): int
    {
        $sent = 0;
        $flights = $this->activeBookings($onlyFor)->where('type', 'flight')
            ->where('start_at', '>', $now)
            ->where('start_at', '<=', $now->copy()->addHours(self::MAX_CHECKIN_LEAD_HOURS))
            ->get();

        foreach ($flights as $booking) {
            foreach ($this->recipients($booking, $onlyFor) as $user) {
                $lead = $this->notifications->preferenceFor($user)->checkin_lead_hours;
                $opensAt = $booking->start_at->copy()->subHours($lead);

                if ($now->lt($opensAt)) {
                    continue;
                }

                $sent += (int) (bool) $this->notifications->notify(
                    $user, 'checkin_open', "checkin:{$booking->id}:{$booking->start_at->format('YmdHi')}",
                    "Online check-in is open: {$booking->title}",
                    "Your flight {$booking->title}{$this->reference($booking)} departs {$this->when($booking->start_at)}. "
                        ."Most airlines open online check-in about {$lead} hours before departure, so you can check in on the airline's website or app now.",
                    $this->extra($booking, '/timeline', $opensAt),
                );
            }
        }

        return $sent;
    }

    public function remindFlightsSoon(Carbon $now, ?User $onlyFor = null): int
    {
        $sent = 0;
        $hours = (int) config('reminders.flight_soon_hours');
        $flights = $this->activeBookings($onlyFor)->where('type', 'flight')
            ->where('start_at', '>', $now)
            ->where('start_at', '<=', $now->copy()->addHours($hours))
            ->get();

        foreach ($flights as $booking) {
            foreach ($this->recipients($booking, $onlyFor) as $user) {
                $sent += (int) (bool) $this->notifications->notify(
                    $user, 'flight_soon', "flight:{$booking->id}:{$booking->start_at->format('YmdHi')}",
                    "Your flight departs within {$hours} hours: {$booking->title}",
                    "{$booking->title} departs {$this->when($booking->start_at)}. "
                        ."Keep your passport, any visa and the booking reference{$this->reference($booking)} ready.",
                    $this->extra($booking, '/timeline', $booking->start_at->copy()->subHours($hours)),
                );
            }
        }

        return $sent;
    }

    /**
     * Payment due dates and free-cancellation deadlines, a few days ahead (the traveler's lead days).
     */
    public function remindBookingDeadline(string $type, string $column, Carbon $now, ?User $onlyFor = null): int
    {
        $sent = 0;
        $bookings = $this->activeBookings($onlyFor)
            ->where($column, '>', $now)
            ->where($column, '<=', $now->copy()->addDays(self::MAX_DEADLINE_LEAD_DAYS))
            ->get();

        foreach ($bookings as $booking) {
            /** @var Carbon $deadline */
            $deadline = $booking->{$column};

            foreach ($this->recipients($booking, $onlyFor) as $user) {
                $leadDays = $this->notifications->preferenceFor($user)->deadline_lead_days;

                if ($now->lt($deadline->copy()->subDays($leadDays))) {
                    continue;
                }

                [$title, $message] = $type === 'payment_due'
                    ? ["Payment due: {$booking->title}",
                        'Pay'.($booking->price !== null ? ' $'.number_format($booking->price, 2) : '')
                        ." by {$this->when($deadline)} to keep this {$booking->type} booking{$this->reference($booking)}."]
                    : ["Free cancellation ends soon: {$booking->title}",
                        "If your plans change, cancel {$booking->title}{$this->reference($booking)} before {$this->when($deadline)} to avoid a charge."];

                $sent += (int) (bool) $this->notifications->notify(
                    $user, $type, "{$type}:{$booking->id}:{$deadline->format('YmdHi')}", $title, $message,
                    $this->extra($booking, '/bookings', $deadline),
                );
            }
        }

        return $sent;
    }

    /**
     * R6: for each upcoming trip, warns travelers whose passport needs a visa for the destination.
     * The suggested apply-by date is the first booking's date minus the lead days for that visa type.
     */
    public function remindVisaDeadline(Carbon $now, ?User $onlyFor = null): int
    {
        $sent = 0;
        $firstStarts = $this->activeBookings($onlyFor)
            ->whereNotNull('budget_id')
            ->where('start_at', '>', $now)
            ->groupBy('budget_id')
            ->selectRaw('budget_id, min(start_at) as first_start')
            ->pluck('first_start', 'budget_id');

        $trips = Budget::with('destination')->whereIn('id', $firstStarts->keys())->get();

        foreach ($trips as $trip) {
            $start = Carbon::parse($firstStarts[$trip->id]);
            $users = User::whereIn('id', $this->peopleOnTrip($trip->id))
                ->whereNotNull('passport_country')
                ->when($onlyFor, fn (Builder $query) => $query->whereKey($onlyFor->id))
                ->get();

            foreach ($users as $user) {
                $check = $this->visas->forBudget($trip, $user)['result'];

                if ($check === null || ! $check['found'] || ! ($check['needs_action'] ?? false)) {
                    continue;
                }

                $leadDays = (int) (config("reminders.visa_lead_days.{$check['requirement']}") ?? 30);
                $applyBy = $start->copy()->startOfDay()->subDays($leadDays);
                $remindFrom = $applyBy->copy()->subDays($this->notifications->preferenceFor($user)->deadline_lead_days);

                if ($now->lt($remindFrom)) {
                    continue;
                }

                $destination = $check['destination']['name'];
                $applyText = $applyBy->lte($now)
                    ? 'Apply as soon as possible: the suggested apply-by date has passed.'
                    : "Apply by {$applyBy->format('D j M Y')} ({$leadDays} days before you travel).";

                [$title, $message] = $check['requirement'] === 'no_admission'
                    ? ["Entry not permitted: {$destination}",
                        "{$check['summary']} Your trip \"{$trip->title}\" starts {$start->format('D j M Y')}. Check the official source before you travel."]
                    : ["Visa needed for {$trip->title}",
                        "{$check['summary']} Your trip starts {$start->format('D j M Y')}. {$applyText}"];

                $sent += (int) (bool) $this->notifications->notify(
                    $user, 'visa_deadline',
                    "visa:{$trip->id}:{$check['passport']['code']}:{$check['destination']['code']}:{$start->format('Ymd')}",
                    $title, $message,
                    [
                        'url' => "/visa?passport={$check['passport']['code']}&destination={$check['destination']['code']}",
                        'budget_id' => $trip->id,
                        'scheduled_at' => $applyBy,
                    ],
                );
            }
        }

        return $sent;
    }

    /**
     * R17 (Travel Document Vault) is built by a teammate. Once a documents table with
     * user_id and expires_at exists, travelers are warned before a document expires.
     */
    public function remindDocumentExpiry(Carbon $now, ?User $onlyFor = null): int
    {
        if (! Schema::hasTable('documents') || ! Schema::hasColumns('documents', ['user_id', 'expires_at'])) {
            return 0;
        }

        $sent = 0;
        $labelColumn = collect(['title', 'name', 'type'])->first(fn (string $column): bool => Schema::hasColumn('documents', $column));
        $documents = DB::table('documents')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $now->copy()->addDays((int) config('reminders.document_warning_days')))
            ->when($onlyFor, fn ($query) => $query->where('user_id', $onlyFor->id))
            ->get();

        foreach ($documents as $document) {
            $user = User::find($document->user_id);

            if ($user === null) {
                continue;
            }

            $expires = Carbon::parse($document->expires_at);
            $label = $labelColumn ? (string) $document->{$labelColumn} : 'A travel document';

            $sent += (int) (bool) $this->notifications->notify(
                $user, 'document_expiry', "document:{$document->id}:{$expires->format('Ymd')}",
                "Document expires soon: {$label}",
                "{$label} expires on {$expires->format('D j M Y')}. Many countries need a passport valid for 3 to 6 months after you arrive, so renew it in time.",
                ['url' => '/documents', 'scheduled_at' => $expires],
            );
        }

        return $sent;
    }

    /**
     * On a travel day (a flight, a night in a booked stay or an activity), sends one summary
     * of the day at the traveler's digest time.
     */
    public function sendDailyDigest(Carbon $now, ?User $onlyFor = null): int
    {
        $dayStart = $now->copy()->startOfDay();
        $dayEnd = $now->copy()->endOfDay();

        $bookings = $this->activeBookings($onlyFor)
            ->where('start_at', '<=', $dayEnd)
            ->where(function (Builder $query) use ($dayStart): void {
                $query->where('start_at', '>=', $dayStart)->orWhere('end_at', '>=', $dayStart);
            })
            ->orderBy('start_at')
            ->get();

        /** @var array<int, array{user: User, lines: list<array{0: string, 1: string}>}> $plans */
        $plans = [];

        foreach ($bookings as $booking) {
            $line = $this->digestLine($booking, $dayStart, $dayEnd);

            foreach ($this->recipients($booking, $onlyFor) as $user) {
                $plans[$user->id]['user'] = $user;
                $plans[$user->id]['lines'][] = $line;
            }
        }

        $sent = 0;

        foreach ($plans as $plan) {
            $user = $plan['user'];
            $digestAt = Carbon::parse($dayStart->format('Y-m-d').' '.$this->notifications->preferenceFor($user)->digest_time);

            if ($now->lt($digestAt)) {
                continue;
            }

            $lines = collect($plan['lines'])->sortBy(fn (array $line): string => $line[0]);

            $sent += (int) (bool) $this->notifications->notify(
                $user, 'daily_digest', "digest:{$dayStart->format('Y-m-d')}",
                "Your travel plan for {$dayStart->format('D j M')}",
                $lines->pluck(1)->implode("\n"),
                ['url' => '/timeline', 'scheduled_at' => $digestAt],
            );
        }

        return $sent;
    }

    /**
     * @return array{0: string, 1: string} sort key and text
     */
    private function digestLine(Booking $booking, Carbon $dayStart, Carbon $dayEnd): array
    {
        $startsToday = $booking->start_at->between($dayStart, $dayEnd);
        $endsToday = $booking->end_at !== null && $booking->end_at->between($dayStart, $dayEnd);
        $time = fn (CarbonInterface $at): string => $at->format('H:i');

        [$at, $text] = match (true) {
            $booking->type === 'flight' && $startsToday => [$booking->start_at, "{$time($booking->start_at)}  Flight departs: {$booking->title}"],
            $booking->type === 'flight' && $endsToday => [$booking->end_at, "{$time($booking->end_at)}  Flight lands: {$booking->title}"],
            $booking->type === 'stay' && $startsToday => [$booking->start_at, "{$time($booking->start_at)}  Check in: {$booking->title}"],
            $booking->type === 'stay' && $endsToday => [$booking->end_at, "{$time($booking->end_at)}  Check out: {$booking->title}"],
            $booking->type === 'stay' => [$dayStart, "Staying at {$booking->title}"],
            $startsToday => [$booking->start_at, "{$time($booking->start_at)}  {$booking->title}"],
            default => [$dayStart, "Continues today: {$booking->title}"],
        };

        return [$at->format('Y-m-d H:i').':'.$booking->id, $text.$this->reference($booking)];
    }

    /**
     * Bookings that are not cancelled, limited to what $onlyFor can see.
     *
     * @return Builder<Booking>
     */
    private function activeBookings(?User $onlyFor): Builder
    {
        $query = $onlyFor ? $this->timeline->visibleBookings($onlyFor) : Booking::query();

        return $query->where('status', '!=', 'cancelled');
    }

    /**
     * The person who saved the booking and, for a group trip, its owner and active members.
     *
     * @return Collection<int, User>
     */
    private function recipients(Booking $booking, ?User $onlyFor): Collection
    {
        $ids = collect([$booking->user_id]);

        if ($booking->budget_id !== null) {
            $ids = $ids->merge($this->peopleOnTrip($booking->budget_id));
        }

        $ids = $ids->filter()->unique();

        if ($onlyFor !== null) {
            return $ids->contains($onlyFor->id) ? collect([$onlyFor]) : collect();
        }

        return User::whereIn('id', $ids)->get();
    }

    /**
     * @return list<int>
     */
    private function peopleOnTrip(int $budgetId): array
    {
        return $this->tripPeople[$budgetId] ??= collect([Budget::whereKey($budgetId)->value('user_id')])
            ->merge(TripMember::active()->where('budget_id', $budgetId)->pluck('user_id'))
            ->filter()->unique()->map(fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * @return array{url: string, budget_id: int|null, booking_id: int, scheduled_at: CarbonInterface}
     */
    private function extra(Booking $booking, string $url, CarbonInterface $scheduledAt): array
    {
        return ['url' => $url, 'budget_id' => $booking->budget_id, 'booking_id' => $booking->id, 'scheduled_at' => $scheduledAt];
    }

    private function reference(Booking $booking): string
    {
        return $booking->confirmation_number ? " (ref {$booking->confirmation_number})" : '';
    }

    private function when(CarbonInterface $at): string
    {
        return $at->format('D j M Y, H:i');
    }
}
