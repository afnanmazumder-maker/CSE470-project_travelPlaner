<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * R10: what a stay booking reserved (dates, guests, rooms, price lines) and the cancellation
 * and payment rules it was booked under.
 */
class StayBookingDetail extends Model
{
    protected $fillable = [
        'booking_id', 'accommodation_id', 'check_in', 'check_out', 'guests', 'rooms', 'price_per_night',
        'room_cost', 'cleaning_fee', 'tax_percent', 'taxes', 'total', 'free_cancellation_days', 'pay_at_property',
    ];

    protected function casts(): array
    {
        return [
            'check_in' => 'date:Y-m-d',
            'check_out' => 'date:Y-m-d',
            'guests' => 'integer',
            'rooms' => 'integer',
            'price_per_night' => 'float',
            'room_cost' => 'float',
            'cleaning_fee' => 'float',
            'tax_percent' => 'float',
            'taxes' => 'float',
            'total' => 'float',
            'free_cancellation_days' => 'integer',
            'pay_at_property' => 'boolean',
            'cancellation_fee' => 'float',
            'cancelled_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function accommodation(): BelongsTo
    {
        return $this->belongsTo(Accommodation::class);
    }

    /**
     * @return list<string> each night as Y-m-d
     */
    public static function nightsBetween(Carbon $checkIn, Carbon $checkOut): array
    {
        $nights = [];

        for ($night = $checkIn->copy()->startOfDay(); $night->lt($checkOut->copy()->startOfDay()); $night->addDay()) {
            $nights[] = $night->format('Y-m-d');
        }

        return $nights;
    }
}
