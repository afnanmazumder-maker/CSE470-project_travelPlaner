<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'start_date' => ['nullable', 'date', 'required_with:end_date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date', 'required_with:start_date'],
            'travelers' => ['required', 'integer', 'between:1,20'],
            'destination_ids' => ['required', 'array', 'min:1', 'max:10'],
            'destination_ids.*' => ['integer', 'distinct', 'exists:destinations,id'],
        ];
    }
}
