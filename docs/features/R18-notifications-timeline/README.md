# R18 — Notifications, Reminders and Trip Timeline

**Owner:** Ramisa Faria (24101084) · **Branch:** `feature/Ramisa`

> SRS R18: Scheduled email and in-app alerts for check-in opening, flights within 24 hours, visa deadlines,
> payments, and document expiry; a daily digest on travel days; one timeline of flights, stays, and activities;
> and notification preferences.

## What it does

- **Reminder scan** (`php artisan reminders:send`, scheduled every 15 minutes) over saved bookings (R9/R10):
  - **Online check-in opens**: a flight is within the traveler's check-in lead time (default 48 hours).
  - **Flight within 24 hours**.
  - **Payment due** and **free cancellation ends**: the deadline is within the traveler's lead days (default 3).
  - **Visa deadline (R6)**: for each upcoming trip, if the traveler's saved passport needs a visa for the
    destination, a suggested apply-by date is the first booking's date minus 7 days (ETA), 21 days (e-visa)
    or 30 days (embassy visa). The reminder comes a few days before that date.
  - **Document expiry (R17)**: ready for the Travel Document Vault. When a `documents` table with `user_id` and
    `expires_at` exists, travelers are warned 90 days before a document expires. Until then the check does nothing.
  - **Daily digest on travel days**: at the traveler's digest time (default 07:00), one summary of the day:
    flights, check-in and check-out, nights in a stay and activities.
- **Group trips (R16)**: reminders for a booking in a group trip go to the trip owner and every active member,
  not to pending invites.
- **Each reminder is sent once**: a dedupe key per traveler (for example `checkin:12:202612030800`) stops repeats
  however often the scan runs. If a booking's date changes, the new date gets a new reminder.
- **In-app inbox** with a 🔔 header bell and unread count, mark as read, mark all as read, delete, and a
  "Check for reminders now" button that runs the scan for the signed-in traveler only.
- **Email copies** (the log mailer in development; set SMTP in `.env` for real email).
- **Notification settings**: inbox and email on or off overall and per reminder type, the digest on or off and
  its time, the check-in lead time (1–72 hours) and the deadline lead days (1–14).
- **R9 price drops** also appear in the inbox (`StorePriceDropNotification`). R9 already emails them, so R18 adds no second email.
- **Trip timeline**: flights (departs, lands), stays (check in, check out), activities and booking deadlines,
  grouped by day, for all bookings or for one trip, including group trips the traveler has joined.
  Past days are hidden unless asked for. Cancelled bookings stay visible but lose their deadlines.

Times: booking times are local wall-clock times without a time zone (as in R9), so reminders compare them with
the app clock (`APP_TIMEZONE`, UTC by default). The digest time uses the same clock.

## Setup

```
cd backend
php artisan migrate
php artisan reminders:send            # run the scan once
php artisan reminders:send --user=1   # only one traveler's reminders
php artisan schedule:work             # keep running to send reminders every 15 minutes
```

## MVC files in this package

| Layer | Files |
|---|---|
| Model | `backend/app/Models/Notification.php` (table `trip_notifications`), `NotificationPreference.php` |
| | `backend/database/migrations/2026_11_29_100000_create_trip_notifications_table.php`, `…100100_create_notification_preferences_table.php` |
| | `backend/app/Services/NotificationService.php` (send once, inbox and email by preference), `ReminderService.php` (all reminder checks and the digest), `TimelineService.php` |
| | `backend/app/Mail/TripReminderMail.php`, `backend/resources/views/emails/trip-reminder.blade.php`, `backend/config/reminders.php` |
| Controller | `backend/app/Http/Controllers/Api/NotificationController.php`, `TimelineController.php` |
| | Form Requests: `NotificationIndexRequest`, `UpdateNotificationSettingsRequest`, `TimelineRequest`; `backend/app/Policies/NotificationPolicy.php` |
| | `backend/app/Console/Commands/SendReminders.php` (`reminders:send`), `backend/app/Listeners/StorePriceDropNotification.php` |
| View | `frontend/src/pages/Notifications.jsx`, `NotificationSettings.jsx`, `Timeline.jsx`, `frontend/src/components/NotificationBell.jsx`, `frontend/src/notificationFormat.js` |
| Tests | `backend/tests/Feature/ReminderServiceTest.php` (16), `NotificationApiTest.php` (9), `TimelineApiTest.php` (5) |

Shared files touched (appended edits only): `backend/routes/api.php` (one R18 block), `backend/routes/console.php`
(one schedule line), `frontend/src/App.jsx` (3 imports, 3 routes), `frontend/src/components/SiteHeader.jsx`
(the bell), `frontend/src/pages/BudgetDashboard.jsx` (a "Trip timeline" link).

Notes for the team:
- Any feature can send a notification with `NotificationService::notify($user, $type, $dedupeKey, $title, $message, $extra)`.
  Add the type to `config/reminders.php` so it shows in the settings.
- R17: a `documents` table with `user_id` and `expires_at` (and optionally `title`) turns on document-expiry reminders.

## API (all need a login)

| Method | URL | Purpose |
|---|---|---|
| GET | `/api/notifications?filter=all\|unread&page=1` | Inbox, 20 per page, with `unread_count` |
| GET | `/api/notifications/unread-count` | For the bell |
| POST | `/api/notifications/{id}/read`, `/api/notifications/read-all` | Mark as read |
| DELETE | `/api/notifications/{id}` | Delete one |
| GET / PUT | `/api/notification-settings` | Settings (`types: {payment_due: {in_app: true, email: false}}`) |
| POST | `/api/reminders/run` | Send the signed-in traveler's due reminders now |
| GET | `/api/timeline?include_past=0` | Timeline of all visible bookings |
| GET | `/api/budgets/{budget}/timeline` | Timeline of one trip (owner and members only) |
