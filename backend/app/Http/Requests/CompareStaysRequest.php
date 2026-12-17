<?php

namespace App\Http\Requests;

/**
 * R10: 2 to 4 stays to compare for the same dates and party.
 */
class CompareStaysRequest extends StayQuoteRequest
{
    public function rules(): array
    {
        $min = config('stays.limits.compare_min');
        $max = config('stays.limits.compare_max');

        return parent::rules() + [
            'ids' => ['required', 'array', "min:{$min}", "max:{$max}"],
            'ids.*' => ['integer', 'distinct', 'exists:accommodations,id'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'ids.min' => 'Choose at least '.config('stays.limits.compare_min').' stays to compare.',
            'ids.max' => 'You can compare up to '.config('stays.limits.compare_max').' stays at a time.',
        ];
    }
}
