<?php

namespace App\Http\Requests;

/**
 * R10: add a stay to the shortlist (optionally for a trip) with the dates and party to price it for.
 */
class StoreShortlistItemRequest extends StayQuoteRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'accommodation_id' => ['required', 'integer', 'exists:accommodations,id'],
            'budget_id' => ['nullable', 'integer', 'exists:budgets,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
