<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * R10: a traveler registers as a travel agent with their agency details.
 */
class BecomeAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'agency_name' => ['required', 'string', 'max:120'],
            'license_no' => ['required', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
