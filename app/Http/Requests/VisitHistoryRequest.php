<?php

namespace App\Http\Requests;

use App\Enums\VisitStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters for past visits, on the web and in the app's owner screens. */
class VisitHistoryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plate' => ['nullable', 'string', 'max:20'],
            'branch' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(VisitStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.after_or_equal' => 'The end date must be on or after the start date.'];
    }
}
