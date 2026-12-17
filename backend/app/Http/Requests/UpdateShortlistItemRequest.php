<?php

namespace App\Http\Requests;

/**
 * R10: change a shortlisted stay's dates, party or note.
 */
class UpdateShortlistItemRequest extends StayQuoteRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
