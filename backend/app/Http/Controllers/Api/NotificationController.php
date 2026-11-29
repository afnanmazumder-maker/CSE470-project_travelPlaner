<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotificationIndexRequest;
use App\Http\Requests\UpdateNotificationSettingsRequest;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Services\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * R18: the traveler's notification inbox, notification settings and an on-demand reminder scan.
 */
class NotificationController extends Controller
{
    public function index(NotificationIndexRequest $request): JsonResponse
    {
        $user = $request->user();

        $page = Notification::inbox()
            ->where('user_id', $user->id)
            ->when($request->validated('filter') === 'unread', fn ($query) => $query->unread())
            ->with('budget:id,title')
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return response()->json([
            'data' => $page->items(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'unread_count' => $this->unread($request),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->unread($request)]);
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        Gate::authorize('manage', $notification);
        $notification->markAsRead();

        return response()->json(['notification' => $notification, 'unread_count' => $this->unread($request)]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $marked = Notification::where('user_id', $request->user()->id)->unread()->update(['read_at' => now()]);

        return response()->json(['marked' => $marked, 'unread_count' => 0]);
    }

    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        Gate::authorize('manage', $notification);
        $notification->delete();

        return response()->json(['message' => 'Notification deleted', 'unread_count' => $this->unread($request)]);
    }

    public function settings(Request $request): JsonResponse
    {
        return response()->json($this->settingsPayload(NotificationPreference::for($request->user())));
    }

    public function updateSettings(UpdateNotificationSettingsRequest $request): JsonResponse
    {
        $preference = NotificationPreference::for($request->user());
        $data = $request->validated();

        if (array_key_exists('types', $data)) {
            $types = $preference->types ?? [];

            foreach ($data['types'] as $type => $channels) {
                $types[$type] = array_merge($types[$type] ?? [], array_map('boolval', $channels));
            }

            $data['types'] = $types;
        }

        $preference->update($data);

        return response()->json($this->settingsPayload($preference->fresh()));
    }

    /**
     * Sends the signed-in traveler's due reminders now, instead of waiting for the 15-minute schedule.
     */
    public function runReminders(Request $request, ReminderService $reminders): JsonResponse
    {
        $counts = $reminders->scanUpcomingEvents($request->user());

        return response()->json([
            'sent' => $counts,
            'total' => array_sum($counts),
            'unread_count' => $this->unread($request),
        ]);
    }

    private function unread(Request $request): int
    {
        return Notification::inbox()->unread()->where('user_id', $request->user()->id)->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(NotificationPreference $preference): array
    {
        return [
            'email_enabled' => $preference->email_enabled,
            'in_app_enabled' => $preference->in_app_enabled,
            'daily_digest' => $preference->daily_digest,
            'digest_time' => $preference->digest_time,
            'checkin_lead_hours' => $preference->checkin_lead_hours,
            'deadline_lead_days' => $preference->deadline_lead_days,
            'types' => $preference->typeSettings(),
            'timezone' => config('app.timezone'),
        ];
    }
}
