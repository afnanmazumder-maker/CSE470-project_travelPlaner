<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $types = implode(',', array_keys(config('reminders.types')));

        return [
            'email_enabled' => ['sometimes', 'boolean'],
            'in_app_enabled' => ['sometimes', 'boolean'],
            'daily_digest' => ['sometimes', 'boolean'],
            'digest_time' => ['sometimes', 'date_format:H:i'],
            'checkin_lead_hours' => ['sometimes', 'integer', 'min:1', 'max:72'],
            'deadline_lead_days' => ['sometimes', 'integer', 'min:1', 'max:14'],
            'types' => ['sometimes', "array:{$types}"],
            'types.*' => ['array:in_app,email'],
            'types.*.in_app' => ['sometimes', 'boolean'],
            'types.*.email' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'types.array' => 'Unknown notification type.',
            'checkin_lead_hours.max' => 'Check-in reminders can be at most 72 hours before departure.',
            'deadline_lead_days.max' => 'Deadline reminders can be at most 14 days ahead.',
        ];
    }
}
