<?php

/*
| R18: notifications, reminders and the trip timeline.
|
| Booking and flight times are local wall-clock times without a time zone (see R9),
| so reminders compare them with the app clock (config app.timezone).
*/

return [
    // Every notification type, in the order the settings page lists them.
    'types' => [
        'checkin_open' => 'Online check-in opens',
        'flight_soon' => 'Flight within 24 hours',
        'payment_due' => 'Payment due',
        'cancellation_deadline' => 'Free cancellation ends',
        'visa_deadline' => 'Visa deadline',
        'document_expiry' => 'Document expiry',
        'daily_digest' => 'Daily digest on travel days',
        'price_drop' => 'Flight price drop',
    ],

    // R9 already emails price drops itself, so R18 only stores them in the inbox.
    'in_app_only' => ['price_drop'],

    'defaults' => [
        'email_enabled' => true,
        'in_app_enabled' => true,
        'daily_digest' => true,
        'digest_time' => '07:00',
        'checkin_lead_hours' => 48,
        'deadline_lead_days' => 3,
    ],

    // "Flights within 24 hours" (SRS R18).
    'flight_soon_hours' => 24,

    // Suggested days before the trip to apply, by visa type (guidance, not an official rule).
    'visa_lead_days' => [
        'eta' => 7,
        'e_visa' => 21,
        'visa_required' => 30,
        'no_admission' => 0,
    ],

    // Warn this many days before a travel document expires (used once R17 stores documents).
    'document_warning_days' => 90,
];
