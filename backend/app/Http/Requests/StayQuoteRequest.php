<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * R10: dates and party for pricing a stay (shared by quote, compare, shortlist and booking).
 */
class StayQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1', 'max:'.config('stays.limits.max_guests')],
            'rooms' => ['nullable', 'integer', 'min:1', 'max:'.config('stays.limits.max_rooms')],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['check_in', 'check_out'])) {
                    return;
                }

                $nights = (int) Carbon::parse($this->input('check_in'))->diffInDays(Carbon::parse($this->input('check_out')));

                if ($nights > config('stays.limits.max_nights')) {
                    $validator->errors()->add('check_out', 'A stay can be at most '.config('stays.limits.max_nights').' nights.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'check_in.after_or_equal' => 'Check-in cannot be in the past.',
            'check_out.after' => 'Check-out must be after check-in.',
        ];
    }
}
