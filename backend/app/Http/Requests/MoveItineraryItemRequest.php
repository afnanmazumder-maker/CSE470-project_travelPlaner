<?php

namespace App\Http\Requests;

use App\Models\ItineraryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveItineraryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'day_number' => ['required', 'integer', 'min:1'],
            'block' => ['required', Rule::in(ItineraryItem::BLOCKS)],
        ];
    }
}
