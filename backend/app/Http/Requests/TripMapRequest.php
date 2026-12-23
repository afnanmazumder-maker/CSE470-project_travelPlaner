<?php

namespace App\Http\Requests;

use App\Services\RouteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TripMapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::in(array_keys(RouteService::PROFILES))],
        ];
    }
}
