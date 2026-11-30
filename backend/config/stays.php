<?php

/*
| R10: stay policies by property type. The stay listings are fictional demo data (R9 seeder),
| so these are typical values for each type. StayPolicySeeder varies them per stay;
| a stay without its own policy row uses the values for its type.
|
| free_cancellation_days: free cancellation until this many days before check-in (null = non-refundable).
| pay_at_property: pay on arrival; otherwise pay when free cancellation ends (or within a day if non-refundable).
| total_rooms: rooms (or beds in a hostel) the stay can sell per night.
|
| Cancelling after free cancellation ends costs the first night (rooms x price, with tax);
| a non-refundable stay costs the full total. Dates can be changed only while free cancellation is open.
*/

return [
    'policies' => [
        'hotel' => ['total_rooms' => 20, 'max_guests_per_room' => 2, 'free_cancellation_days' => 2, 'tax_percent' => 10.0, 'cleaning_fee' => 0, 'check_in_time' => '14:00', 'check_out_time' => '12:00', 'pay_at_property' => false],
        'hostel' => ['total_rooms' => 30, 'max_guests_per_room' => 1, 'free_cancellation_days' => 1, 'tax_percent' => 7.0, 'cleaning_fee' => 0, 'check_in_time' => '15:00', 'check_out_time' => '10:00', 'pay_at_property' => true],
        'apartment' => ['total_rooms' => 3, 'max_guests_per_room' => 4, 'free_cancellation_days' => 5, 'tax_percent' => 8.0, 'cleaning_fee' => 35, 'check_in_time' => '16:00', 'check_out_time' => '10:00', 'pay_at_property' => false],
        'guesthouse' => ['total_rooms' => 6, 'max_guests_per_room' => 2, 'free_cancellation_days' => 3, 'tax_percent' => 5.0, 'cleaning_fee' => 0, 'check_in_time' => '14:00', 'check_out_time' => '11:00', 'pay_at_property' => true],
        'resort' => ['total_rooms' => 25, 'max_guests_per_room' => 3, 'free_cancellation_days' => 7, 'tax_percent' => 12.0, 'cleaning_fee' => 0, 'check_in_time' => '15:00', 'check_out_time' => '12:00', 'pay_at_property' => false],
    ],

    'limits' => [
        'max_nights' => 30,
        'max_guests' => 20,
        'max_rooms' => 10,
        'compare_min' => 2,
        'compare_max' => 4,
    ],
];
