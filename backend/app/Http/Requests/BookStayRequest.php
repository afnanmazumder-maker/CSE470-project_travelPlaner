<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * R10: book a stay for dates and a party; the price and deadlines come from the stay's policy.
 */
class BookStayRequest extends StayQuoteRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'budget_id' => ['nullable', 'integer', 'exists:budgets,id'],
            'status' => ['required', Rule::in(['planned', 'confirmed'])],
            'confirmation_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
