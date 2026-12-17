<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R10: booking rules of one stay (rooms to sell, capacity, fees, taxes, check-in times, cancellation, payment).
 */
class StayPolicy extends Model
{
    protected $fillable = [
        'accommodation_id', 'total_rooms', 'max_guests_per_room', 'free_cancellation_days', 'tax_percent', 'cleaning_fee',
        'check_in_time', 'check_out_time', 'pay_at_property',
    ];

    protected function casts(): array
    {
        return [
            'total_rooms' => 'integer',
            'max_guests_per_room' => 'integer',
            'free_cancellation_days' => 'integer',
            'tax_percent' => 'float',
            'cleaning_fee' => 'float',
            'pay_at_property' => 'boolean',
        ];
    }

    public function accommodation(): BelongsTo
    {
        return $this->belongsTo(Accommodation::class);
    }

    /**
     * The stay's own policy, or (unsaved) the typical policy for its property type.
     */
    public static function forStay(Accommodation $stay): self
    {
        $policy = static::where('accommodation_id', $stay->id)->first();

        if ($policy === null) {
            $policy = new static(['accommodation_id' => $stay->id] + static::defaultsFor($stay->property_type));
        }

        return $policy;
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultsFor(string $propertyType): array
    {
        return config("stays.policies.{$propertyType}") ?? config('stays.policies.hotel');
    }

    public function isRefundable(): bool
    {
        return $this->free_cancellation_days !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'total_rooms' => $this->total_rooms,
            'max_guests_per_room' => $this->max_guests_per_room,
            'free_cancellation_days' => $this->free_cancellation_days,
            'refundable' => $this->isRefundable(),
            'tax_percent' => $this->tax_percent,
            'cleaning_fee' => $this->cleaning_fee,
            'check_in_time' => $this->check_in_time,
            'check_out_time' => $this->check_out_time,
            'pay_at_property' => $this->pay_at_property,
        ];
    }
}
