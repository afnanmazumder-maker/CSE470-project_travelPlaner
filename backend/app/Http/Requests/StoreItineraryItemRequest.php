<?php

namespace App\Http\Requests;

use App\Models\ItineraryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItineraryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'attraction_id' => ['required', 'integer', 'exists:attractions,id'],
            'day_number' => ['required', 'integer', 'min:1'],
            'block' => ['required', Rule::in(ItineraryItem::BLOCKS)],
        ];
    }
}
