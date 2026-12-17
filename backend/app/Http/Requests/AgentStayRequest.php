<?php

namespace App\Http\Requests;

use App\Models\Accommodation;
use App\Models\Destination;
use App\Services\StaySearchService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * R10: a travel agent's stay listing and its policy (rooms, capacity, fees, check-in times, cancellation, payment).
 */
class AgentStayRequest extends FormRequest
{
    /** A listing must be within this distance of its destination's centre. */
    public const MAX_KM_FROM_CENTRE = 50;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'destination_id' => ['required', 'integer', 'exists:destinations,id'],
            'name' => ['required', 'string', 'max:120'],
            'property_type' => ['required', Rule::in(Accommodation::PROPERTY_TYPES)],
            'price_per_night' => ['required', 'numeric', 'min:5', 'max:5000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['required', 'string', 'max:255'],
            'amenities' => ['present', 'array'],
            'amenities.*' => ['distinct', Rule::in(Accommodation::AMENITIES)],
            'description' => ['nullable', 'string', 'max:1000'],
            'total_rooms' => ['required', 'integer', 'min:1', 'max:500'],
            'max_guests_per_room' => ['required', 'integer', 'min:1', 'max:10'],
            'free_cancellation_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:30'],
            'cleaning_fee' => ['required', 'numeric', 'min:0', 'max:500'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
            'pay_at_property' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['destination_id', 'latitude', 'longitude'])) {
                    return;
                }

                $centre = Destination::find($this->input('destination_id'));
                $km = StaySearchService::distanceKm($centre->latitude, $centre->longitude, (float) $this->input('latitude'), (float) $this->input('longitude'));

                if ($km > self::MAX_KM_FROM_CENTRE) {
                    $validator->errors()->add('latitude', "The location is ".round($km)." km from {$centre->name}; it must be within ".self::MAX_KM_FROM_CENTRE.' km.');
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function listing(): array
    {
        return $this->safe()->only(['destination_id', 'name', 'property_type', 'price_per_night', 'latitude', 'longitude', 'address', 'amenities', 'description']);
    }

    /**
     * @return array<string, mixed>
     */
    public function policy(): array
    {
        return $this->safe()->only([
            'total_rooms', 'max_guests_per_room', 'free_cancellation_days', 'tax_percent', 'cleaning_fee',
            'check_in_time', 'check_out_time', 'pay_at_property',
        ]);
    }
}
